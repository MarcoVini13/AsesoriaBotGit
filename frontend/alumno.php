<?php
require dirname(__DIR__).'/backend/asesorias.php';
require __DIR__.'/layout.php';
startSession();
if (!isset($_SESSION['id'])) redirect('index.php');
$p=db();
$id=(int)$_SESSION['id'];
$u=consulta($p,"SELECT * FROM usuarios WHERE id_usuario=? AND rol='alumno' AND activo=1",[$id])->fetch();
if (!$u) {http_response_code(403);exit('Acceso denegado.');}
$_SESSION['ultimo_acceso']=time();
$nav=['horarios'=>'Buscar horarios','citas'=>'Mis citas','cuenta'=>'Mi cuenta'];
$tab=$_GET['seccion']??'horarios';
if (!is_string($tab) || !isset($nav[$tab])) $tab='horarios';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyForm();
    try {
        $mensaje=atomico($p,function() use($p,$id) {
            if (($_POST['accion']??'')==='reservar') {
                $cita=reservar($p,$id,(int)($_POST['horario']??0),(string)($_POST['tema']??''));
                return "Reserva confirmada. Tu cita es la #$cita.";
            }
            if (($_POST['accion']??'')!=='cancelar') throw new DomainException('Acción inválida.');
            cancelarCita($p,$id,(int)($_POST['cita']??0));
            return 'Tu cita fue cancelada.';
        });
        $tab='citas';
    } catch (DomainException $e) { $mensaje=$e->getMessage(); }
    catch (PDOException $e) { $mensaje='No se guardó el cambio. Intenta de nuevo.'; }
    $_SESSION['mensaje']=$mensaje;
    redirect('alumno.php?seccion='.$tab);
}
portalTop($nav[$tab],$u['nombre_completo'],'Alumno',$tab,$nav);
if (isset($_SESSION['mensaje'])) {echo '<p role="status">'.escape($_SESSION['mensaje']).'</p>';unset($_SESSION['mensaje']);}
if ($tab==='horarios'):
$materia=(int)($_GET['materia']??0);
$asesor=(int)($_GET['asesor']??0);
$horarios=disponibles($p,$materia,$asesor);
?>
<section><form method="get"><label>Materia<select name="materia"><option value="0">Todas</option>
<?php foreach(consulta($p,'SELECT id_materia,nombre FROM materias WHERE activa=1 ORDER BY nombre') as $m): ?>
<option value="<?=$m['id_materia']?>" <?=$materia==(int)$m['id_materia']?'selected':''?>><?=escape($m['nombre'])?></option><?php endforeach ?>
</select></label><label>Asesor<select name="asesor"><option value="0">Todos</option>
<?php foreach(consulta($p,"SELECT id_usuario,nombre_completo FROM usuarios WHERE rol='asesor' AND activo=1 ORDER BY nombre_completo") as $a): ?>
<option value="<?=$a['id_usuario']?>" <?=$asesor==(int)$a['id_usuario']?'selected':''?>><?=escape($a['nombre_completo'])?></option><?php endforeach ?>
</select></label><button>Buscar</button></form></section>
<section><h2>Horarios disponibles</h2><?php if (!$horarios): ?><p>No hay horarios para esta búsqueda.</p><?php endif ?>
<?php foreach ($horarios as $h): ?><article><strong><?=escape(resumenHorario($h))?></strong>
<p><?=escape($h['nombre_completo'].' · '.$h['modalidad'].' · '.$h['lugar_o_enlace'])?> · Lugares: <?=(int)$h['cupo_disponible']?></p>
<form method="post" onsubmit="return confirm('¿Confirmar esta reserva?')"><input type="hidden" name="csrf" value="<?=escape($_SESSION['csrf'])?>">
<input type="hidden" name="horario" value="<?=(int)$h['id_horario']?>"><label>Tema a tratar<input name="tema" maxlength="255" required></label>
<button name="accion" value="reservar">Reservar cita</button></form></article><?php endforeach ?></section>
<?php elseif ($tab==='citas'): $citas=citasUsuario($p,$id,'alumno'); ?>
<section><?php if (!$citas): ?><p>Aún no tienes citas.</p><?php endif ?>
<?php foreach ($citas as $c): ?><article><strong>#<?=$c['id_cita']?> · <?=escape(resumenHorario($c))?></strong>
<p><?=escape($c['asesor'].' · '.$c['modalidad'].' · '.$c['lugar_o_enlace'])?></p><p><?=escape($c['tema'].' · '.str_replace('_',' ',$c['estado']))?></p>
<?php if ($c['estado']==='pendiente' && strtotime($c['fecha'].' '.$c['hora_inicio'])>=time()+3600): ?>
<form method="post" onsubmit="return confirm('¿Cancelar esta cita?')"><input type="hidden" name="csrf" value="<?=escape($_SESSION['csrf'])?>">
<input type="hidden" name="cita" value="<?=$c['id_cita']?>"><button name="accion" value="cancelar">Cancelar cita</button></form><?php endif ?></article><?php endforeach ?></section>
<?php else: ?><section><p><?=escape($u['nombre_completo'])?></p><p><?=escape($u['correo'])?></p><a href="vinculacion.php">Vincular Telegram</a></section>
<?php endif; portalBottom(); ?>
