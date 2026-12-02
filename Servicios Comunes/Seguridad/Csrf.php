<?php
/*
 * Protección CSRF para las operaciones del personal (sesión autenticada).
 * El token vive en la sesión; las vistas lo publican en <meta name="csrf-token">
 * y sigsm.js lo envía en cada POST (campo "csrf" o cabecera X-CSRF-Token).
 */
declare(strict_types=1);

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf_personal'])) {
            $_SESSION['csrf_personal'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_personal'];
    }

    public static function regenerar(): void
    {
        $_SESSION['csrf_personal'] = bin2hex(random_bytes(32));
    }

    public static function valido(): bool
    {
        $esperado = $_SESSION['csrf_personal'] ?? '';
        $recibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
        return is_string($recibido) && $esperado !== '' && hash_equals($esperado, $recibido);
    }
}
