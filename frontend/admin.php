<?php
require dirname(__DIR__) . '/backend/app.php';
startSession();
if (!isset($_SESSION['id'])) redirect('index.php');
$p = db();
$q = $p->prepare('SELECT nombre_completo, rol, activo FROM usuarios WHERE id_usuario = ?');
$q->execute([$_SESSION['id']]);
$u = $q->fetch();
if (!$u || !$u['activo'] || $u['rol'] !== 'administrador') { http_response_code(403); exit('Acceso denegado.'); }
$_SESSION['ultimo_acceso'] = time();
function campo(string $key, int $max): string {
    $v = $_POST[$key] ?? '';
    if (!is_string($v) || trim($v) === '' || mb_strlen(trim($v)) > $max) throw new InvalidArgumentException('Revisa los campos del formulario.');
    return trim($v);
}
function identificador(string $key): int {
    $v = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if ($v === false) throw new InvalidArgumentException('Identificador inválido.');
    return $v;
}
 $tab = $_GET['seccion'] ?? 'materias';
if (!in_array($tab, ['materias','asesores','asignaciones','cuenta'], true)) $tab='materias';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyForm();
    try {
        switch ($_POST['accion'] ?? '') {
            case 'crear':
                $p->prepare('INSERT INTO materias (clave,nombre) VALUES (?,?)')->execute([campo('clave',20),campo('nombre',120)]); break;
            case 'editar':
                $p->prepare('UPDATE materias SET clave=?,nombre=? WHERE id_materia=?')->execute([campo('clave',20),campo('nombre',120),identificador('materia')]); break;
            case 'eliminar':
                $p->prepare('DELETE FROM materias WHERE id_materia=?')->execute([identificador('materia')]); break;
            case 'estado':
                $p->prepare('UPDATE materias SET activa=1-activa WHERE id_materia=?')->execute([identificador('materia')]); break;
            case 'asesor':
                $correo = campo('correo',120);
                $pw = $_POST['password'] ?? '';
                if (!filter_var($correo,FILTER_VALIDATE_EMAIL) || !is_string($pw) || strlen($pw)<10 || strlen($pw)>72 || str_contains($pw,"\0")) throw new InvalidArgumentException('Correo inválido o contraseña fuera de 10 a 72 bytes.');
                $p->prepare("INSERT INTO usuarios (nombre_completo,correo,password_hash,rol) VALUES (?,?,?,'asesor')")->execute([campo('nombre',120),$correo,password_hash($pw,PASSWORD_DEFAULT)]); break;
            case 'asignar':
                $q=$p->prepare("INSERT INTO asesor_materia (id_asesor,id_materia) SELECT u.id_usuario,m.id_materia FROM usuarios u CROSS JOIN materias m WHERE u.id_usuario=? AND u.rol='asesor' AND u.activo=1 AND m.id_materia=? AND m.activa=1");
                $q->execute([identificador('asesor'),identificador('materia')]);
                if (!$q->rowCount()) throw new InvalidArgumentException('Selecciona un asesor y materia activos.'); break;
            case 'quitar':
                $p->prepare('DELETE FROM asesor_materia WHERE id_asignacion=?')->execute([identificador('asignacion')]); break;
            default: throw new InvalidArgumentException('Acción desconocida.');
        }
        $_SESSION['admin_msg']='Cambio guardado correctamente.';
    } catch (InvalidArgumentException $e) { $_SESSION['admin_msg']=$e->getMessage(); }
      catch (PDOException $e) { $_SESSION['admin_msg']='No se pudo guardar. Revisa duplicados o registros relacionados.'; }
    redirect('admin.php?seccion='.$tab);
}
$materias=$p->query('SELECT * FROM materias ORDER BY nombre')->fetchAll();
$asesores=$p->query("SELECT id_usuario,nombre_completo,correo,activo FROM usuarios WHERE rol='asesor' ORDER BY nombre_completo")->fetchAll();
$asignaciones=$p->query('SELECT a.id_asignacion,u.nombre_completo,m.nombre FROM asesor_materia a JOIN usuarios u ON u.id_usuario=a.id_asesor JOIN materias m ON m.id_materia=a.id_materia ORDER BY u.nombre_completo,m.nombre')->fetchAll();
function token(): void { echo '<input type="hidden" name="csrf" value="'.escape($_SESSION['csrf']).'">'; }
require __DIR__.'/layout.php';
$titles=['materias'=>'Materias','asesores'=>'Asesores','asignaciones'=>'Asignaciones','cuenta'=>'Mi cuenta'];
portalTop($titles[$tab], $u['nombre_completo'], 'Administrador', $tab, ['materias'=>'Materias','asesores'=>'Asesores','asignaciones'=>'Asignaciones','cuenta'=>'Mi cuenta']);
?>

<p><a href="reporte.php">Reporte de asesorías por periodo</a></p>
<?php if(isset($_SESSION['admin_msg'])): ?><p class="notice" role="status"><?= escape($_SESSION['admin_msg']) ?></p><?php unset($_SESSION['admin_msg']); endif; ?>
<?php if($tab==='materias'): ?><section><h2>Nueva materia</h2><form method="post"><?php token(); ?><input type="hidden" name="accion" value="crear"><label>Clave<input name="clave" maxlength="20" required></label><label>Nombre<input name="nombre" maxlength="120" required></label><button>Crear materia</button></form></section>
<section><h2>Materias registradas</h2><?php foreach($materias as $m): ?><article><form method="post"><?php token(); ?><input type="hidden" name="materia" value="<?= (int)$m['id_materia'] ?>"><label>Clave<input name="clave" maxlength="20" required value="<?= escape($m['clave']) ?>"></label><label>Nombre<input name="nombre" maxlength="120" required value="<?= escape($m['nombre']) ?>"></label><p><?= $m['activa']?'Activa':'Inactiva' ?></p><button name="accion" value="editar">Guardar cambios</button><button name="accion" value="estado" formnovalidate><?= $m['activa']?'Desactivar':'Activar' ?></button><button name="accion" value="eliminar" formnovalidate onclick="return confirm('¿Eliminar esta materia del catálogo?')">Eliminar</button></form></article><?php endforeach; ?></section>
<?php elseif($tab==='asesores'): ?><section><h2>Registrar asesor</h2><form method="post"><?php token(); ?><input type="hidden" name="accion" value="asesor"><label>Nombre completo<input name="nombre" maxlength="120" required></label><label>Correo<input name="correo" type="email" maxlength="120" required></label><label>Contraseña inicial<input name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required></label><button>Registrar asesor</button></form><h3>Asesores registrados</h3><?php foreach($asesores as $a): ?><p><?= escape($a['nombre_completo']) ?> — <?= escape($a['correo']) ?></p><?php endforeach; ?></section>
<?php elseif($tab==='asignaciones'): ?><section><h2>Asignar materia</h2><form method="post"><?php token(); ?><input type="hidden" name="accion" value="asignar"><label>Asesor<select name="asesor" required><option value="">Selecciona</option><?php foreach($asesores as $a): if(!$a['activo']) continue; ?><option value="<?= (int)$a['id_usuario'] ?>"><?= escape($a['nombre_completo']) ?></option><?php endforeach; ?></select></label><label>Materia<select name="materia" required><option value="">Selecciona</option><?php foreach($materias as $m): if(!$m['activa']) continue; ?><option value="<?= (int)$m['id_materia'] ?>"><?= escape($m['nombre']) ?></option><?php endforeach; ?></select></label><button>Asignar materia</button></form></section>
<section><h2>Asignaciones actuales</h2><?php foreach($asignaciones as $a): ?><article><?= escape($a['nombre_completo']) ?> — <?= escape($a['nombre']) ?><form method="post"><?php token(); ?><input type="hidden" name="asignacion" value="<?= (int)$a['id_asignacion'] ?>"><button name="accion" value="quitar">Quitar asignación</button></form></article><?php endforeach; ?></section><?php else: ?><section><h2>Datos de tu cuenta</h2><p><?= escape($u['nombre_completo']) ?></p><p>Administrador</p><a href="vinculacion.php">Vincular Telegram</a></section><?php endif; ?><?php portalBottom(); ?>
