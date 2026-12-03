<?php
declare(strict_types=1);
require_once __DIR__.'/app.php';

function consulta(PDO $p, string $sql, array $args = []): PDOStatement
{
    $q = $p->prepare($sql);
    $q->execute($args);
    return $q;
}

function atomico(PDO $p, callable $accion): mixed
{
    $p->beginTransaction();
    try {
        $resultado = $accion();
        $p->commit();
        return $resultado;
    } catch (Throwable $e) {
        $p->rollBack();
        throw $e;
    }
}

function disponibles(PDO $p, int $materia = 0, int $asesor = 0): array
{
    return consulta($p, "SELECT h.*, m.nombre, a.nombre_completo FROM v_horarios_disponibilidad h
        JOIN materias m ON m.id_materia=h.id_materia AND m.activa=1
        JOIN usuarios a ON a.id_usuario=h.id_asesor AND a.activo=1
        WHERE h.estado='disponible' AND TIMESTAMP(h.fecha,h.hora_inicio)>=NOW()+INTERVAL 2 HOUR
        AND (?=0 OR h.id_materia=?) AND (?=0 OR h.id_asesor=?) ORDER BY h.fecha,h.hora_inicio,h.id_horario",
        [$materia,$materia,$asesor,$asesor])->fetchAll();
}

function citasUsuario(PDO $p, int $id, string $rol, bool $activas=false): array
{
    $propio = $rol==='asesor' ? 'h.id_asesor' : 'c.id_alumno';
    $condicion = $activas ? " AND c.estado='pendiente' AND TIMESTAMP(h.fecha,h.hora_fin)>NOW()" : '';
    return consulta($p,"SELECT c.*,h.fecha,h.hora_inicio,h.hora_fin,h.modalidad,h.lugar_o_enlace,
        m.nombre,a.nombre_completo AS asesor,u.nombre_completo AS alumno FROM citas c
        JOIN horarios h ON h.id_horario=c.id_horario JOIN materias m ON m.id_materia=h.id_materia
        JOIN usuarios a ON a.id_usuario=h.id_asesor JOIN usuarios u ON u.id_usuario=c.id_alumno
        WHERE $propio=? $condicion ORDER BY h.fecha,h.hora_inicio,c.id_cita",[$id])->fetchAll();
}

function aviso(PDO $p,int $usuario,int $cita,string $tipo): void
{
    consulta($p,"INSERT INTO avisos_pendientes(id_usuario,id_cita,tipo) VALUES(?,?,?)
        ON DUPLICATE KEY UPDATE id_cita=VALUES(id_cita)",[$usuario,$cita,$tipo]);
}

// El llamador abre una transacción común al portal y al webhook.
function reservar(PDO $p,int $alumno,int $horario,string $tema): int
{
    $tema=trim($tema);
    if ($tema==='' || mb_strlen($tema)>255) throw new DomainException('Escribe un tema de 1 a 255 caracteres.');
    $u=consulta($p,"SELECT id_usuario FROM usuarios WHERE id_usuario=? AND rol='alumno' AND activo=1 FOR UPDATE",[$alumno])->fetch();
    if (!$u) throw new DomainException('Se requiere una cuenta activa de alumno.');
    $h=consulta($p,"SELECT h.* FROM horarios h JOIN materias m ON m.id_materia=h.id_materia AND m.activa=1
        JOIN usuarios a ON a.id_usuario=h.id_asesor AND a.activo=1 WHERE h.id_horario=? AND h.estado='disponible'
        AND TIMESTAMP(h.fecha,h.hora_inicio)>=NOW()+INTERVAL 2 HOUR FOR UPDATE",[$horario])->fetch();
    if (!$h) throw new DomainException('El horario ya no está disponible para reservar con dos horas de anticipación.');
    $activas=consulta($p,"SELECT id_horario FROM citas WHERE id_alumno=? AND estado='pendiente' FOR UPDATE",[$alumno])->fetchAll(PDO::FETCH_COLUMN);
    if (in_array($horario,$activas)) throw new DomainException('Ya tienes una cita en ese horario.');
    if (count($activas)>=3) throw new DomainException('Ya tienes tres citas pendientes.');
    $ocupadas=consulta($p,"SELECT id_cita FROM citas WHERE id_horario=? AND estado IN ('pendiente','atendida','no_asistio') FOR UPDATE",[$horario])->fetchAll();
    if (count($ocupadas)>=$h['cupo_maximo']) throw new DomainException('El horario se llenó. Selecciona otro.');
    consulta($p,'INSERT INTO citas(id_horario,id_alumno,tema) VALUES(?,?,?)',[$horario,$alumno,$tema]);
    $id=(int)$p->lastInsertId();
    aviso($p,$alumno,$id,'confirmacion');
    aviso($p,(int)$h['id_asesor'],$id,'confirmacion');
    return $id;
}

function cancelarCita(PDO $p,int $alumno,int $cita): void
{
    $r=consulta($p,"SELECT h.id_asesor FROM citas c JOIN horarios h ON h.id_horario=c.id_horario
        WHERE c.id_cita=? AND c.id_alumno=? AND c.estado='pendiente'
        AND TIMESTAMP(h.fecha,h.hora_inicio)>=NOW()+INTERVAL 1 HOUR FOR UPDATE",[$cita,$alumno])->fetch();
    if (!$r) throw new DomainException('Solo puedes cancelar una cita propia pendiente con al menos una hora de anticipación.');
    consulta($p,"UPDATE citas SET estado='cancelada_alumno',cancelada_en=GREATEST(NOW(),reservada_en) WHERE id_cita=?",[$cita]);
    aviso($p,(int)$r['id_asesor'],$cita,'cancelacion_alumno');
}

function generarCodigo(PDO $p,int $id): string
{
    $u=consulta($p,'SELECT telegram_chat_id FROM usuarios WHERE id_usuario=? AND activo=1 FOR UPDATE',[$id])->fetch();
    if (!$u || $u['telegram_chat_id']!==null) throw new DomainException('Esta cuenta ya está vinculada o está inactiva.');
    consulta($p,'DELETE FROM codigos_vinculacion WHERE id_usuario=? AND usado_en IS NULL',[$id]);
    $codigo=strtoupper(bin2hex(random_bytes(8)));
    consulta($p,'INSERT INTO codigos_vinculacion(id_usuario,codigo_hash,expira_en) VALUES(?,?,NOW()+INTERVAL 10 MINUTE)',[$id,hash('sha256',$codigo)]);
    return $codigo;
}

function vincular(PDO $p,int $chat,string $codigo): string
{
    $r=consulta($p,"SELECT v.id_codigo,u.id_usuario,u.nombre_completo FROM codigos_vinculacion v
        JOIN usuarios u ON u.id_usuario=v.id_usuario WHERE codigo_hash=? AND expira_en>NOW() AND usado_en IS NULL
        AND activo=1 AND telegram_chat_id IS NULL FOR UPDATE",[hash('sha256',strtoupper(trim($codigo)))])->fetch();
    if (!$r) throw new DomainException('El código venció o ya fue utilizado. Genera otro en el portal.');
    consulta($p,'UPDATE usuarios SET telegram_chat_id=? WHERE id_usuario=?',[$chat,$r['id_usuario']]);
    consulta($p,'UPDATE codigos_vinculacion SET usado_en=NOW() WHERE id_codigo=?',[$r['id_codigo']]);
    return 'Cuenta vinculada a '.$r['nombre_completo'].'.';
}

function resumenHorario(array $h): string
{
    return $h['nombre'].' · '.$h['fecha'].' '.substr($h['hora_inicio'],0,5).'–'.substr($h['hora_fin'],0,5);
}

