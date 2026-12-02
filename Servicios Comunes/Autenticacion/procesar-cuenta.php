<?php
/* Cambio de la propia contraseña (requiere la actual). */
declare(strict_types=1);

require_once __DIR__ . '/AuthController.php';

$auth = new AuthController();
$auth->iniciarEndpoint(['cambiar-contrasena' => []], 'cuenta');

$actual = (string) ($_POST['actual'] ?? '');
$nueva = (string) ($_POST['nueva'] ?? '');
$repetir = (string) ($_POST['repetir'] ?? '');
$minimo = Parametros::entero('seguridad.contrasena_min');

$modelo = new UsuarioModelo();
if (!$modelo->verificarContrasena($auth->idUsuario(), $actual)) {
    Auditoria::registrarSeguro('usuario.contrasena.cambio_fallido', 'usuario', $auth->idUsuario(), 'Contraseña actual incorrecta');
    Http::json(false, 'La contraseña actual no es correcta.');
}
if (mb_strlen($nueva) < $minimo || mb_strlen($nueva) > 200) {
    Http::json(false, "La nueva contraseña debe tener al menos $minimo caracteres.");
}
if ($nueva !== $repetir) {
    Http::json(false, 'Las contraseñas nuevas no coinciden.');
}
if (hash_equals($actual, $nueva)) {
    Http::json(false, 'La nueva contraseña debe ser distinta de la actual.');
}
if (preg_match('/^(.)\1+$/', $nueva) || in_array(mb_strtolower($nueva), ['1234567890', 'contraseña1', 'password123', 'qwertyuiop', '12345678910'], true)) {
    Http::json(false, 'La contraseña es demasiado fácil de adivinar.');
}
$modelo->cambiarContrasenaPropia($auth->idUsuario(), $nueva);
$_SESSION['debe_cambiar_contrasena'] = false;
Auditoria::registrar('usuario.contrasena.cambio', 'usuario', $auth->idUsuario());
Http::json(true, 'Contraseña actualizada.');
