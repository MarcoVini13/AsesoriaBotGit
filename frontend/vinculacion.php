<?php
require dirname(__DIR__).'/backend/asesorias.php';
startSession();
if (!isset($_SESSION['id'])) redirect('index.php');
$p=db();
$id=(int)$_SESSION['id'];
$u=consulta($p,'SELECT telegram_chat_id FROM usuarios WHERE id_usuario=? AND activo=1',[$id])->fetch();
if (!$u) {http_response_code(403);exit('Acceso denegado.');}
$_SESSION['ultimo_acceso']=time();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyForm();
    try {
        $codigo=atomico($p,fn()=>generarCodigo($p,$id));
        $_SESSION['vinculo']="Envía /vincular $codigo en el chat privado del bot antes de 10 minutos.";
    } catch (DomainException $e) {$_SESSION['vinculo']=$e->getMessage();}
    redirect('vinculacion.php');
}
renderTop('Vincular Telegram');
?>
<section class="card"><h1>Vincular Telegram</h1>
<?php if(isset($_SESSION['vinculo'])): ?><p role="status"><?=escape($_SESSION['vinculo'])?></p><?php unset($_SESSION['vinculo']);endif ?>
<?php if ($u['telegram_chat_id']===null): ?><form method="post"><input type="hidden" name="csrf" value="<?=escape($_SESSION['csrf'])?>"><button>Generar código de un solo uso</button></form><?php else: ?><p>Tu cuenta ya está vinculada.</p><?php endif ?>
<a href="panel.php">Volver al panel</a></section></main></body></html>
