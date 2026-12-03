<?php
require dirname(__DIR__).'/backend/asesorias.php';
startSession();
if (!isset($_SESSION['id'])) redirect('index.php');
$p=db();
if (!consulta($p,"SELECT id_usuario FROM usuarios WHERE id_usuario=? AND rol='administrador' AND activo=1",[$_SESSION['id']])->fetch()) {
    http_response_code(403);exit('Acceso denegado.');
}
$_SESSION['ultimo_acceso']=time();
$inicio=$_GET['inicio']??date('Y-m-01');
$fin=$_GET['fin']??date('Y-m-t');
function fechaReporte($valor): bool {
    if (!is_string($valor)) return false;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$valor);
    return $d && $d->format('Y-m-d')===$valor;
}
$valido=fechaReporte($inicio) && fechaReporte($fin) && $inicio<=$fin;
renderTop('Reporte de asesorías');
?>
<section class="card"><h1>Asesorías por materia y asesor</h1><form method="get">
<label>Desde<input type="date" name="inicio" required value="<?=escape(is_string($inicio)?$inicio:'')?>"></label>
<label>Hasta<input type="date" name="fin" required value="<?=escape(is_string($fin)?$fin:'')?>"></label><button>Consultar</button></form>
<?php if (!$valido): ?><p role="alert">Revisa las fechas del periodo.</p><?php else:
$filas=consulta($p,"SELECT m.nombre,u.nombre_completo,COUNT(*) AS total,SUM(c.estado='atendida') AS atendidas,
 SUM(c.estado IN ('cancelada_alumno','cancelada_asesor')) AS canceladas FROM citas c JOIN horarios h ON h.id_horario=c.id_horario
 JOIN materias m ON m.id_materia=h.id_materia JOIN usuarios u ON u.id_usuario=h.id_asesor
 WHERE h.fecha BETWEEN ? AND ? GROUP BY m.id_materia,m.nombre,u.id_usuario,u.nombre_completo ORDER BY m.nombre,u.nombre_completo",[$inicio,$fin])->fetchAll();
if (!$filas): ?><p>No hay citas en el periodo.</p><?php endif; foreach($filas as $f): ?>
<article><strong><?=escape($f['nombre'].' · '.$f['nombre_completo'])?></strong><p>Registradas: <?=$f['total']?> · Atendidas: <?=$f['atendidas']?> · Canceladas: <?=$f['canceladas']?></p></article>
<?php endforeach;endif ?><a href="admin.php">Volver al panel</a></section></main></body></html>
