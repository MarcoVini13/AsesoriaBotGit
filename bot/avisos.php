<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/backend/asesorias.php';
$p=db();
$token=settings()['telegram_token']??'';
if ($token==='' || !extension_loaded('curl')) {fwrite(STDERR,"Configura telegram_token y cURL.\n");exit(1);}
consulta($p,"INSERT INTO avisos_pendientes(id_usuario,id_cita,tipo)
    SELECT c.id_alumno,c.id_cita,'recordatorio' FROM citas c JOIN horarios h ON h.id_horario=c.id_horario
    WHERE h.fecha=CURDATE()+INTERVAL 1 DAY AND c.estado='pendiente'
    ON DUPLICATE KEY UPDATE id_cita=VALUES(id_cita)");
consulta($p,'DELETE FROM telegram_actualizaciones WHERE creado<NOW()-INTERVAL 7 DAY');
$fallos=0;
while (true) {
    $procesado=atomico($p,function() use($p,$token,&$fallos) {
        $r=consulta($p,"SELECT n.*,u.telegram_chat_id,u.activo,c.estado,h.fecha,h.hora_inicio,m.nombre,
            a.nombre_completo AS asesor,s.nombre_completo AS alumno FROM avisos_pendientes n
            JOIN usuarios u ON u.id_usuario=n.id_usuario JOIN citas c ON c.id_cita=n.id_cita
            JOIN horarios h ON h.id_horario=c.id_horario JOIN materias m ON m.id_materia=h.id_materia
            JOIN usuarios a ON a.id_usuario=h.id_asesor JOIN usuarios s ON s.id_usuario=c.id_alumno
            WHERE n.enviado IS NULL AND n.proximo<=NOW() ORDER BY n.id_aviso LIMIT 1 FOR UPDATE")->fetch();
        if (!$r) return false;
        $tipo=$r['tipo'];
        $obsoleto=($tipo==='recordatorio' && ($r['estado']!=='pendiente' || $r['fecha']!==date('Y-m-d',strtotime('tomorrow'))))
            || ($tipo==='confirmacion' && $r['estado']!=='pendiente');
        if ($obsoleto) {
            consulta($p,'DELETE FROM avisos_pendientes WHERE id_aviso=?',[$r['id_aviso']]);
            return true;
        }
        $titulo=match($tipo) {
            'recordatorio'=>'Mañana tienes asesoría', 'confirmacion'=>'Reserva confirmada',
            'cancelacion_alumno'=>'El alumno canceló', 'cancelacion_asesor'=>'El asesor canceló'
        };
        $texto=$titulo.' · Cita #'.$r['id_cita']."\n".$r['nombre'].' · '.$r['fecha'].' '.substr($r['hora_inicio'],0,5)."\n".$r['alumno'].' · '.$r['asesor'];
        $ok=false;
        $permanente=!$r['activo'] || $r['telegram_chat_id']===null;
        $demora=300;
        if (!$permanente) {
            $api=curl_init('https://api.telegram.org/bot'.$token.'/sendMessage');
            curl_setopt_array($api,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>8,
                CURLOPT_POSTFIELDS=>['chat_id'=>$r['telegram_chat_id'],'text'=>$texto]]);
            $res=json_decode((string)curl_exec($api),true);
            $ok=($res['ok']??false)===true;
            $permanente=in_array($res['error_code']??0,[400,403],true);
            $demora=max($demora,(int)($res['parameters']['retry_after']??0));
        }
        consulta($p,'INSERT INTO bitacora_notificaciones(id_usuario,id_cita,tipo,mensaje_resumen,estado_envio) VALUES(?,?,?,?,?)',
            [$r['id_usuario'],$r['id_cita'],$tipo,mb_substr($texto,0,255),$ok?'enviado':'fallido']);
        if ($ok || $permanente) consulta($p,'UPDATE avisos_pendientes SET enviado=NOW() WHERE id_aviso=?',[$r['id_aviso']]);
        else {consulta($p,'UPDATE avisos_pendientes SET proximo=TIMESTAMPADD(SECOND,?,NOW()) WHERE id_aviso=?',[$demora,$r['id_aviso']]);$fallos++;}
        return true;
    });
    if (!$procesado) break;
}
exit($fallos?1:0);
