<?php
require dirname(__DIR__).'/bot/comandos.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') {header('Allow: POST',true,405);exit;}
$secret=settings()['webhook_secret']??'';
if ($secret==='' || !hash_equals($secret,$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']??'')) {http_response_code(403);exit;}
$update=json_decode(file_get_contents('php://input'),true);
if (!is_int($update['update_id']??null)) {http_response_code(400);exit;}
$cb=$update['callback_query']??null;
$m=$cb['message']??$update['message']??[];
$chat=$m['chat']['id']??null;
$sender=$cb['from']['id']??$m['from']['id']??null;
if (($m['chat']['type']??'')!=='private' || !is_int($chat) || $sender!==$chat ||
    (!is_string($cb['data']??null) && !is_string($m['text']??null))) {http_response_code(204);exit;}
$p=db();
try {
    $r=atomico($p,function() use($p,$update,$m,$chat,$cb) {
        $id=$update['update_id'];
        consulta($p,"INSERT INTO telegram_actualizaciones(id_update,respuesta) VALUES(?,'') ON DUPLICATE KEY UPDATE id_update=VALUES(id_update)",[$id]);
        $prev=consulta($p,'SELECT respuesta FROM telegram_actualizaciones WHERE id_update=? FOR UPDATE',[$id])->fetchColumn();
        if ($prev!=='') return json_decode($prev,true,512,JSON_THROW_ON_ERROR);
        consulta($p,"INSERT INTO telegram_flujos(chat_id,datos,actualizado) VALUES(?,'{}',NOW()) ON DUPLICATE KEY UPDATE chat_id=VALUES(chat_id)",[$chat]);
        $f=json_decode(consulta($p,"SELECT IF(actualizado>=NOW()-INTERVAL 30 MINUTE,datos,'{}') FROM telegram_flujos WHERE chat_id=? FOR UPDATE",[$chat])->fetchColumn(),true);
        try { $r=dialogoBot($p,$chat,$m['text']??'',$cb['data']??null,$f); }
        catch (DomainException $e) {$r=pantalla($e->getMessage());$f=[];}
        consulta($p,'UPDATE telegram_flujos SET datos=?,actualizado=NOW() WHERE chat_id=?',[json_encode($f,JSON_THROW_ON_ERROR),$chat]);
        consulta($p,'UPDATE telegram_actualizaciones SET respuesta=? WHERE id_update=?',[json_encode($r,JSON_THROW_ON_ERROR),$id]);
        return $r;
    });
} catch (PDOException $e) {http_response_code(503);exit;}
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['method'=>'sendMessage','chat_id'=>$chat]+$r,JSON_UNESCAPED_UNICODE);
