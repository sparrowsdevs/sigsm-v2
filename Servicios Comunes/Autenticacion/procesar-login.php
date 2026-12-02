<?php
/**
 * Endpoint AJAX de inicio de sesión: recibe cédula + contraseña por POST y
 * devuelve JSON. Sin sesión previa (no aplica CSRF de personal).
 */
declare(strict_types=1);

require_once __DIR__ . '/AuthController.php';

Http::manejarErroresJson('login');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Http::json(false, 'Método no permitido.', [], 405);
}

$cedula = trim((string) ($_POST['cedula'] ?? ''));
$contrasena = (string) ($_POST['contrasena'] ?? '');

if ($cedula === '' || $contrasena === '') {
    Http::json(false, 'Debe completar cédula y contraseña.');
}
if (!preg_match('/^\d{7,8}$/', $cedula) || strlen($contrasena) > 200) {
    Http::json(false, 'Cédula o contraseña incorrectas, o cuenta no habilitada.');
}

$auth = new AuthController();
$resultado = $auth->iniciarSesion($cedula, $contrasena);
if (!$resultado['exito']) {
    Http::json(false, $resultado['mensaje']);
}

$volver = Http::rutaInternaSegura(is_string($_POST['volver'] ?? null) ? $_POST['volver'] : null);
$destino = !empty($_SESSION['debe_cambiar_contrasena'])
    ? '/Servicios%20Comunes/Vista%20General/mi-cuenta.php?cambio=1'
    : ($volver ?? '/Servicios%20Comunes/Vista%20General/inicio.php');

Http::json(true, $resultado['mensaje'], ['redireccion' => $destino]);
