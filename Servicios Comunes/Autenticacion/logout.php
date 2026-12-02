<?php
/** Cierra la sesión (queda auditado) y vuelve al login. */
declare(strict_types=1);

require_once __DIR__ . '/AuthController.php';

$auth = new AuthController();
$auth->cerrarSesion();

header('Location: /index.php');
exit;
