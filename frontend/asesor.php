<?php
require dirname(__DIR__).'/backend/asesorias.php';
require __DIR__.'/layout.php';
startSession();
if (!isset($_SESSION['id'])) redirect('index.php');
$p=db(); $id=(int)$_SESSION['id'];
$q=$p->prepare("SELECT nombre_completo,correo FROM usuarios WHERE id_usuario=? AND rol='asesor' AND activo=1");$q->execute([$id]);$u=$q->fetch();
if(!$u){http_response_code(403);exit('Acceso denegado.');}
$_SESSION['ultimo_acceso']=time();
date_default_timezone_set('America/Mexico_City');
function fechaValida($s){return is_string($s)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$s)&&checkdate((int)substr($s,5,2),(int)substr($s,8,2),(int)substr($s,0,4));}
function entero($k){$v=filter_var($_POST[$k]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$v)throw new InvalidArgumentException('Selecciona un registro válido.');return $v;}
function campoAsesor($k,$max){$v=$_POST[$k]??'';if(!is_string($v)||trim($v)===''||mb_strlen($v)>$max)throw new InvalidArgumentException('Revisa los campos.');return trim($v);}
function csrfAsesor(){echo '<input type="hidden" name="csrf" value="'.escape($_SESSION['csrf']).'">';}
$day=$_GET['fecha']??date('Y-m-d');if(!fechaValida($day))$day=date('Y-m-d');
$week=(new DateTimeImmutable($day))->modify('monday this week');$start=$week->format('Y-m-d');$end=$week->modify('+6 days')->format('Y-m-d');
$diaria=($_GET['vista']??'semana')==='dia';
if ($diaria) {$week=new DateTimeImmutable($day);$start=$day;$end=$day;}
$tab=$_GET['seccion']??'agenda';if(!in_array($tab,['agenda','disponibilidad','cuenta'],true))$tab='agenda';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verifyForm();try{
 $p->beginTransaction();
 $q=$p->prepare('SELECT id_usuario FROM usuarios WHERE id_usuario=? FOR UPDATE');$q->execute([$id]);$q->fetch();
 switch($_POST['accion']??''){
 case 'editar':
 case 'crear':
 $m=entero('materia');$c=entero('cupo');$f=$_POST['fecha']??'';$a=$_POST['inicio']??'';$b=$_POST['fin']??'';$mod=$_POST['modalidad']??'';$l=campoAsesor('lugar',200);
 if(!fechaValida($f)||!is_string($a)||!is_string($b)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$a)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$b)||$a>=$b||strtotime("$f $a")<=time()||$c>100||!in_array($mod,['presencial','en_linea'],true))throw new InvalidArgumentException('Revisa fecha, horas, modalidad y cupo (1 a 100).');
 $q=$p->prepare('SELECT a.id_asignacion FROM asesor_materia a JOIN materias m ON m.id_materia=a.id_materia WHERE a.id_asesor=? AND a.id_materia=? AND m.activa=1 FOR UPDATE');$q->execute([$id,$m]);if(!$q->fetch())throw new InvalidArgumentException('Materia no asignada o inactiva.');
 $editar=($_POST['accion']==='editar')?entero('horario'):0;
 if ($editar) {
     $actual=consulta($p,"SELECT * FROM horarios WHERE id_horario=? AND id_asesor=? AND estado='disponible' AND TIMESTAMP(fecha,hora_inicio)>NOW() FOR UPDATE",[$editar,$id])->fetch();
     if (!$actual) throw new InvalidArgumentException('Solo puedes editar horarios futuros propios.');
     $ocupacion=consulta($p,"SELECT COUNT(*) FROM citas WHERE id_horario=? AND estado IN ('pendiente','atendida','no_asistio')",[$editar])->fetchColumn();
     if ($c<$ocupacion) throw new InvalidArgumentException('El cupo no cubre las citas existentes.');
     if ($ocupacion && [$m,$f,$a,$b,$mod,$l] != [$actual['id_materia'],$actual['fecha'],substr($actual['hora_inicio'],0,5),substr($actual['hora_fin'],0,5),$actual['modalidad'],$actual['lugar_o_enlace']])
         throw new InvalidArgumentException('Con citas reservadas solo puedes ajustar el cupo. Para reprogramar, cancela el horario y publica otro.');
 }
 $q=$p->prepare("SELECT id_horario FROM horarios WHERE id_asesor=? AND fecha=? AND estado='disponible' AND hora_inicio<? AND hora_fin>? AND id_horario<>? FOR UPDATE");$q->execute([$id,$f,$b,$a,$editar]);if($q->fetch())throw new InvalidArgumentException('El horario se traslapa con otro existente.');
 if ($editar) {
     consulta($p,'UPDATE horarios SET id_materia=?,fecha=?,hora_inicio=?,hora_fin=?,modalidad=?,lugar_o_enlace=?,cupo_maximo=? WHERE id_horario=?',[$m,$f,$a,$b,$mod,$l,$c,$editar]);
     $day=$f;break;
 }
 $p->prepare('INSERT INTO horarios(id_asesor,id_materia,fecha,hora_inicio,hora_fin,modalidad,lugar_o_enlace,cupo_maximo) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$m,$f,$a,$b,$mod,$l,$c]);$day=$f;break;
 case 'cancelar':
 $h=entero('horario');$q=$p->prepare("SELECT * FROM horarios WHERE id_horario=? AND id_asesor=? AND estado='disponible' FOR UPDATE");$q->execute([$h,$id]);$r=$q->fetch();if(!$r||strtotime($r['fecha'].' '.$r['hora_inicio'])<=time())throw new InvalidArgumentException('Solo puedes cancelar horarios futuros propios.');
 foreach (consulta($p,"SELECT id_cita,id_alumno FROM citas WHERE id_horario=? AND estado='pendiente' FOR UPDATE",[$h]) as $cita) {
     aviso($p,(int)$cita['id_alumno'],(int)$cita['id_cita'],'cancelacion_asesor');
 }
 $p->prepare("UPDATE horarios SET estado='cancelado' WHERE id_horario=?")->execute([$h]);$p->prepare("UPDATE citas SET estado='cancelada_asesor',cancelada_en=GREATEST(NOW(),reservada_en) WHERE id_horario=? AND estado='pendiente'")->execute([$h]);break;
 case 'asistencia':
 $c=entero('cita');$estado=$_POST['estado']??'';$obs=$_POST['observaciones']??'';if(!in_array($estado,['atendida','no_asistio'],true)||!is_string($obs)||mb_strlen($obs)>2000)throw new InvalidArgumentException('Revisa asistencia y observaciones.');
 $q=$p->prepare("SELECT c.id_cita,h.fecha,h.hora_inicio FROM citas c JOIN horarios h ON h.id_horario=c.id_horario WHERE c.id_cita=? AND h.id_asesor=? AND h.estado='disponible' AND c.estado='pendiente' FOR UPDATE");$q->execute([$c,$id]);$r=$q->fetch();if(!$r||strtotime($r['fecha'].' '.$r['hora_inicio'])>time())throw new InvalidArgumentException('La cita no está disponible para registrar asistencia.');
 $p->prepare('UPDATE citas SET estado=?,observaciones=? WHERE id_cita=?')->execute([$estado,$obs,$c]);break;
 default:throw new InvalidArgumentException('Acción inválida.');}
 $p->commit();$_SESSION['asesor_msg']='Cambio guardado correctamente.';
 }catch(Throwable $e){if($p->inTransaction())$p->rollBack();$_SESSION['asesor_msg']=$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar el cambio.';}
 redirect('asesor.php?seccion='.$tab.'&fecha='.$day);
}
$q=$p->prepare('SELECT m.id_materia,m.nombre FROM materias m JOIN asesor_materia a ON a.id_materia=m.id_materia WHERE a.id_asesor=? AND m.activa=1 ORDER BY m.nombre');$q->execute([$id]);$materias=$q->fetchAll();
$q=$p->prepare('SELECT h.*,m.nombre FROM horarios h JOIN materias m ON m.id_materia=h.id_materia WHERE h.id_asesor=? AND h.fecha BETWEEN ? AND ? ORDER BY h.hora_inicio');$q->execute([$id,$start,$end]);$horarios=$q->fetchAll();
$q=$p->prepare('SELECT c.*,u.nombre_completo,h.fecha,h.hora_inicio,h.hora_fin,m.nombre FROM citas c JOIN horarios h ON h.id_horario=c.id_horario JOIN usuarios u ON u.id_usuario=c.id_alumno JOIN materias m ON m.id_materia=h.id_materia WHERE h.id_asesor=? AND h.fecha BETWEEN ? AND ? ORDER BY h.fecha,h.hora_inicio');$q->execute([$id,$start,$end]);$citas=$q->fetchAll();
$editar=isset($_GET['editar']) ? consulta($p,"SELECT * FROM horarios WHERE id_horario=? AND id_asesor=? AND estado='disponible' AND TIMESTAMP(fecha,hora_inicio)>NOW()",[(int)$_GET['editar'],$id])->fetch() : null;
portalTop(['agenda'=>'Agenda del asesor','disponibilidad'=>'Disponibilidad','cuenta'=>'Mi cuenta'][$tab],$u['nombre_completo'],'Asesor',$tab,['agenda'=>'Mi agenda','disponibilidad'=>'Disponibilidad','cuenta'=>'Mi cuenta']);
?>
<style>.week{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:16px}.week a{padding:10px 16px;border:1px solid #0F2C59;border-radius:6px;color:#0F2C59;text-decoration:none;background:white}.agenda-grid{display:grid;grid-template-columns:minmax(0,3fr) minmax(230px,1fr);gap:24px}.days{display:grid;grid-template-columns:repeat(7,minmax(105px,1fr));overflow:auto}.day{border:1px solid #dbe3ee;padding:8px;min-height:180px}.slot{background:#e7edf5;border-left:3px solid #0F2C59;padding:8px;margin:8px 0;overflow-wrap:anywhere}.slot.cancelado{background:#eee;border-color:#64748b}.slot button{font-size:11px;padding:4px;min-height:30px}.availability form{display:block}.availability label{margin-bottom:12px}.availability button{width:100%}textarea{width:100%;border:1px solid #c4d0df;border-radius:6px;padding:8px;font:inherit}@media(max-width:1100px){.agenda-grid{grid-template-columns:1fr}}</style>
<?php if(isset($_SESSION['asesor_msg'])): ?><p class="notice" role="status"><?=escape($_SESSION['asesor_msg'])?></p><?php unset($_SESSION['asesor_msg']);endif;?>
<?php if($tab==='cuenta'):?><section><h2>Datos de tu cuenta</h2><p><?=escape($u['nombre_completo'])?></p><p><?=escape($u['correo'])?></p><a href="vinculacion.php">Vincular Telegram</a></section><?php else:?>
<p><a href="?seccion=agenda&amp;fecha=<?=$day?>&amp;vista=dia">Agenda del día</a> · <a href="?seccion=agenda&amp;fecha=<?=$day?>">Agenda semanal</a></p><div class="week"><h2><?=escape($start)?> — <?=escape($end)?></h2><div><a href="?seccion=<?=$tab?>&vista=<?=$diaria?'dia':'semana'?>&fecha=<?=$week->modify($diaria?'-1 day':'-7 days')->format('Y-m-d')?>">‹</a> <a href="?seccion=<?=$tab?>">Hoy</a> <a href="?seccion=<?=$tab?>&vista=<?=$diaria?'dia':'semana'?>&fecha=<?=$week->modify($diaria?'+1 day':'+7 days')->format('Y-m-d')?>">›</a></div></div>
<div class="agenda-grid"><section><h2><?=$diaria?'Agenda del día':'Agenda semanal'?></h2><div class="days"><?php foreach(($diaria ? [['Lun','Mar','Mié','Jue','Vie','Sáb','Dom'][(int)$week->format('N')-1]] : ['Lun','Mar','Mié','Jue','Vie','Sáb','Dom']) as $i=>$label):$d=$week->modify("+$i days")->format('Y-m-d');?><div class="day"><strong><?=$label?> <?=substr($d,8)?></strong><?php foreach($horarios as $h):if($h['fecha']!==$d)continue;?><div class="slot <?=escape($h['estado'])?>"><strong><?=substr($h['hora_inicio'],0,5)?>–<?=substr($h['hora_fin'],0,5)?></strong><p><?=escape($h['nombre'])?></p><p><?=escape($h['estado'])?> · Cupo <?=(int)$h['cupo_maximo']?></p><?php if($h['estado']==='disponible'&&strtotime($d.' '.$h['hora_inicio'])>time()):?><a href="?seccion=disponibilidad&amp;fecha=<?=$d?>&amp;editar=<?=$h['id_horario']?>#disponibilidad">Editar</a><form method="post" onsubmit="return confirm('¿Cancelar este horario y sus citas pendientes?')"><?php csrfAsesor();?><input type="hidden" name="horario" value="<?=(int)$h['id_horario']?>"><button name="accion" value="cancelar">Cancelar</button></form><?php endif;?></div><?php endforeach;?></div><?php endforeach;?></div></section>
<section class="availability" id="disponibilidad"><h2><?=$editar?'Editar horario':'Disponibilidad'?></h2><form method="post"><?php csrfAsesor();?><input type="hidden" name="horario" value="<?=(int)($editar['id_horario']??0)?>"><label>Materia<select name="materia" required><option value="">Selecciona</option><?php foreach($materias as $m):?><option value="<?=(int)$m['id_materia']?>" <?=($editar['id_materia']??0)==$m['id_materia']?'selected':''?>><?=escape($m['nombre'])?></option><?php endforeach;?></select></label><label>Día<input type="date" name="fecha" value="<?=escape($editar['fecha']??'')?>" min="<?=date('Y-m-d')?>" required></label><label>Inicio<input type="time" name="inicio" value="<?=escape(substr($editar['hora_inicio']??'',0,5))?>" required></label><label>Fin<input type="time" name="fin" value="<?=escape(substr($editar['hora_fin']??'',0,5))?>" required></label><label>Modalidad<select name="modalidad"><option value="presencial">Presencial</option><option value="en_linea" <?=($editar['modalidad']??'')==='en_linea'?'selected':''?>>En línea</option></select></label><label>Lugar o enlace<input name="lugar" value="<?=escape($editar['lugar_o_enlace']??'')?>" maxlength="200" required></label><label>Cupo<input type="number" name="cupo" min="1" max="100" value="<?=(int)($editar['cupo_maximo']??1)?>" required></label><button name="accion" value="<?=$editar?'editar':'crear'?>"><?=$editar?'Guardar cambios':'Habilitar horario'?></button></form></section></div>
<section><h2>Estudiantes del periodo</h2><?php if(!$citas):?><p>No hay citas registradas.</p><?php endif;foreach($citas as $c):?><article><strong><?=escape($c['nombre_completo'])?> · <?=escape($c['nombre'])?></strong><p><?=escape($c['fecha'])?> · <?=substr($c['hora_inicio'],0,5)?> · <?=escape($c['estado'])?></p><p>Tema: <?=escape($c['tema'])?></p><?php if($c['estado']==='pendiente'&&strtotime($c['fecha'].' '.$c['hora_inicio'])<=time()):?><form method="post"><?php csrfAsesor();?><input type="hidden" name="cita" value="<?=(int)$c['id_cita']?>"><label>Asistencia<select name="estado"><option value="atendida">Asistió</option><option value="no_asistio">No asistió</option></select></label><label>Observaciones<textarea name="observaciones" maxlength="2000"></textarea></label><button name="accion" value="asistencia">Guardar asistencia</button></form><?php elseif($c['observaciones']!==null):?><p><?=escape($c['observaciones'])?></p><?php endif;?></article><?php endforeach;?></section><?php endif;portalBottom();?>
