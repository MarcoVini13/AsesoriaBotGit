<?php
require dirname(__DIR__).'/backend/asesorias.php';
startSession();
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verifyForm();
    $nombre=trim((string)($_POST['nombre']??''));
    $correo=trim((string)($_POST['correo']??''));
    $matricula=trim((string)($_POST['matricula']??''));
    $clave=$_POST['clave']??'';
    try {
        if ($nombre==='' || mb_strlen($nombre)>120 || $matricula==='' || mb_strlen($matricula)>20
            || !filter_var($correo,FILTER_VALIDATE_EMAIL) || strlen($correo)>120 || !is_string($clave)
            || strlen($clave)<10 || strlen($clave)>72 || str_contains($clave,"\0"))
            throw new DomainException('Revisa tus datos. La contraseña debe tener entre 10 y 72 bytes.');
        consulta(db(),"INSERT INTO usuarios(nombre_completo,matricula,correo,password_hash,rol) VALUES(?,?,?,?,'alumno')",
            [$nombre,$matricula,$correo,password_hash($clave,PASSWORD_DEFAULT)]);
        redirect('index.php?registro=1');
    } catch (DomainException $e) { $error=$e->getMessage(); }
    catch (PDOException $e) { $error='No se completó el registro. Revisa si el correo o la matrícula ya tienen cuenta.'; }
}
renderTop('Registro de alumno');
?>
<section class="card"><h1>Registro de alumno</h1>
<?php if ($error): ?><p role="alert"><?=escape($error)?></p><?php endif ?>
<form method="post"><input type="hidden" name="csrf" value="<?=escape($_SESSION['csrf'])?>">
<label>Nombre completo<input name="nombre" maxlength="120" required></label>
<label>Matrícula<input name="matricula" maxlength="20" required></label>
<label>Correo<input type="email" name="correo" maxlength="120" required></label>
<label>Contraseña<input type="password" name="clave" autocomplete="new-password" minlength="10" maxlength="72" required></label>
<button>Registrar cuenta</button></form><a href="index.php">Volver al acceso</a></section></main></body></html>
