<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/backend/asesorias.php';

function pantalla(string $texto,array $botones=[]): array
{
    $r=['text'=>$texto];
    if ($botones) $r['reply_markup']=['inline_keyboard'=>$botones];
    return $r;
}

function teclado(array $filas,int $pagina,string $nonce): array
{
    $pagina=max(0,min($pagina,(int)floor(max(0,count($filas)-1)/6)));
    $botones=[];
    foreach (array_slice($filas,$pagina*6,6) as [$titulo,$accion]) {
        $botones[][]=['text'=>mb_substr($titulo,0,100),'callback_data'=>"$nonce:$accion"];
    }
    $nav=[];
    if ($pagina>0) $nav[]=['text'=>'Anterior','callback_data'=>$nonce.':pag:'.($pagina-1)];
    if (($pagina+1)*6<count($filas)) $nav[]=['text'=>'Siguiente','callback_data'=>$nonce.':pag:'.($pagina+1)];
    if ($nav) $botones[]=$nav;
    return $botones;
}

function menuBot(PDO $p,array &$f,array $u,int $pagina=0): array
{
    $filas=[];
    switch ($f['paso']) {
        case 'materias':
            $titulo='Selecciona una materia.';
            foreach (consulta($p,"SELECT DISTINCT h.id_materia,m.nombre FROM v_horarios_disponibilidad h JOIN materias m ON m.id_materia=h.id_materia AND m.activa=1 JOIN usuarios a ON a.id_usuario=h.id_asesor AND a.activo=1 WHERE h.estado='disponible' AND TIMESTAMP(h.fecha,h.hora_inicio)>=NOW()+INTERVAL 2 HOUR ORDER BY m.nombre") as $m)
                $filas[]=[$m['nombre'],'mat:'.$m['id_materia']];
            break;
        case 'horarios':
            $titulo='Selecciona un horario para ver sus detalles.';
            foreach (disponibles($p,$f['materia']) as $h)
                $filas[]=[$h['fecha'].' '.substr($h['hora_inicio'],0,5).' · '.$h['nombre_completo'],'hora:'.$h['id_horario']];
            break;
        default:
            $titulo=$f['modo']==='cancelar'?'Selecciona la cita que deseas cancelar.':'Selecciona una cita para ver los detalles.';
            foreach (citasUsuario($p,(int)$u['id_usuario'],$u['rol'],true) as $c)
                $filas[]=['#'.$c['id_cita'].' · '.resumenHorario($c),'cita:'.$c['id_cita']];
    }
    if (!$filas) return pantalla('No hay opciones disponibles. Escribe /ayuda para continuar.');
    return pantalla($titulo,teclado($filas,$pagina,$f['nonce']));
}

function dialogoBot(PDO $p,int $chat,string $texto,?string $callback,array &$f): array
{
    [$cmd,$arg]=array_pad(preg_split('/\s+/',trim($texto),2),2,'');
    $cmd=strtolower(explode('@',$cmd)[0]);
    $u=consulta($p,'SELECT id_usuario,nombre_completo,rol FROM usuarios WHERE telegram_chat_id=? AND activo=1',[$chat])->fetch();
    if ($callback!==null) {
        [$nonce,$accion,$valor]=array_pad(explode(':',$callback,3),3,'');
        if ($callback==='ayuda') return dialogoBot($p,$chat,'/ayuda',null,$f);
        if (!isset($f['nonce']) || !hash_equals($f['nonce'],$nonce)) return pantalla('Este menú venció. Abre otro con el comando correspondiente.');
        if (!$u) throw new DomainException('Vincula tu cuenta desde el portal.');
        $f['nonce']=bin2hex(random_bytes(5));
        if ($accion==='pag') return menuBot($p,$f,$u,(int)$valor);
        if ($accion==='mat' && $f['paso']==='materias') {
            $f['materia']=(int)$valor;
            $f['paso']='horarios';
            return menuBot($p,$f,$u);
        }
        if ($accion==='hora' && $f['paso']==='horarios') {
            foreach (disponibles($p,$f['materia']) as $h) {
                if ($h['id_horario']!=(int)$valor) continue;
                $detalle=resumenHorario($h)."\n".$h['nombre_completo'].' · '.$h['modalidad'].' · '.$h['lugar_o_enlace'].' · Cupo disponible: '.$h['cupo_disponible'];
                if ($f['modo']!=='reservar') return pantalla($detalle);
                $f['horario']=(int)$valor;
                $f['detalle']=$detalle;
                $f['paso']='tema';
                return pantalla($detalle."\nEscribe el tema que quieres tratar.");
            }
            throw new DomainException('Ese horario ya no está disponible. Consulta /horarios.');
        }
        if ($accion==='cita' && $f['paso']==='citas') {
            foreach (citasUsuario($p,(int)$u['id_usuario'],$u['rol'],true) as $c) {
                if ($c['id_cita']!=(int)$valor) continue;
                $detalle=resumenHorario($c)."\n".$c['alumno'].' · '.$c['asesor']."\n".$c['tema'].' · '.$c['lugar_o_enlace'];
                if ($f['modo']!=='cancelar') return pantalla($detalle);
                $f['cita']=(int)$valor;
                $f['paso']='confirmar';
                return pantalla($detalle."\n¿Confirmas la cancelación?",teclado([['Sí, cancelar','si'],['Conservar cita','no']],0,$f['nonce']));
            }
            throw new DomainException('La cita ya no está activa.');
        }
        if ($f['paso']==='confirmar' && $accion==='no') { $f=[];return pantalla('Operación descartada.'); }
        if ($f['paso']==='confirmar' && $accion==='si' && $u['rol']==='alumno') {
            if ($f['modo']==='reservar') {
                $id=reservar($p,(int)$u['id_usuario'],$f['horario'],$f['tema']);
                $mensaje="Cita #$id confirmada.\n".$f['detalle'];
            } else {
                cancelarCita($p,(int)$u['id_usuario'],$f['cita']);
                $mensaje='Tu cita fue cancelada.';
            }
            $f=[];
            return pantalla($mensaje);
        }
        throw new DomainException('Abre un nuevo menú para continuar.');
    }
    if (!str_starts_with($texto,'/') && ($f['paso']??'')==='tema' && $u && $u['rol']==='alumno') {
        if (trim($texto)==='' || mb_strlen($texto)>255) return pantalla('Escribe un tema de 1 a 255 caracteres.');
        $f['tema']=trim($texto);
        $f['paso']='confirmar';
        return pantalla($f['detalle']."\nTema: ".$f['tema']."\n¿Confirmas la reserva?",teclado([['Confirmar reserva','si'],['Volver a empezar','no']],0,$f['nonce']));
    }
    $f=[];
    if ($cmd==='/start') return pantalla('Bienvenido a PoliAsesor. '.($u?'Cuenta de '.$u['nombre_completo'].'.':'Genera un código en Mi cuenta del portal y envía /vincular CÓDIGO.').' Consulta /ayuda.',[[['text'=>'Ver ayuda','callback_data'=>'ayuda']]]);
    if ($cmd==='/ayuda') return pantalla("/start · Bienvenida\n/vincular CÓDIGO · Conectar tu cuenta\n/materias y /horarios · Disponibilidad\n/reservar · Nueva cita\n/miscitas · Citas o agenda\n/cancelar · Cancelar una cita");
    if ($cmd==='/vincular') return pantalla($u?'Este chat ya está vinculado.':vincular($p,$chat,$arg));
    if (!in_array($cmd,['/materias','/horarios','/reservar','/miscitas','/cancelar'],true)) return pantalla('Comando desconocido. Escribe /ayuda.');
    if (!$u) throw new DomainException('Primero vincula tu cuenta con /vincular CÓDIGO.');
    $modo=substr($cmd,1);
    if (in_array($modo,['reservar','cancelar'],true) && $u['rol']!=='alumno') throw new DomainException('Esta opción corresponde a las cuentas de alumno.');
    if ($modo==='miscitas' && $u['rol']==='administrador') return pantalla('Consulta los reportes desde el portal de administración.');
    $f=['modo'=>$modo,'paso'=>in_array($modo,['miscitas','cancelar'],true)?'citas':'materias','nonce'=>bin2hex(random_bytes(5))];
    return menuBot($p,$f,$u);
}

