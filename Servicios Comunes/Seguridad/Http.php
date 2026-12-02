<?php
/*
 * Utilidades HTTP comunes: detección de HTTPS e IP real detrás del proxy de confianza,
 * respuestas JSON uniformes y escape de salida.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Configuracion/configuracion.php';

/** Error de regla de negocio: el mensaje se puede mostrar al usuario (no es una falla del sistema). */
class ReglaDeNegocioException extends Exception
{
}

final class Http
{
    public static function esHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }
        return SIGSM_CONFIAR_PROXY && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    /** IP del cliente. Solo se confía en X-Forwarded-For si hay un proxy de confianza configurado. */
    public static function ipCliente(): ?string
    {
        if (SIGSM_CONFIAR_PROXY && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $primera = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
            if (filter_var($primera, FILTER_VALIDATE_IP)) {
                return $primera;
            }
        }
        return $_SERVER['REMOTE_ADDR'] ?? null;
    }

    /** Responde JSON y corta la ejecución. */
    public static function json(bool $exito, string $mensaje, array $extra = [], int $codigo = 200): never
    {
        if (!headers_sent()) {
            http_response_code($codigo);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo json_encode(array_merge(['exito' => $exito, 'mensaje' => $mensaje], $extra), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Instala un manejador que nunca expone SQL ni detalles internos: registra en el log
     * del servidor y devuelve un mensaje genérico. Las ReglaDeNegocioException sí se muestran.
     */
    public static function manejarErroresJson(string $contexto): void
    {
        set_exception_handler(static function (Throwable $e) use ($contexto): void {
            if ($e instanceof ReglaDeNegocioException) {
                self::json(false, $e->getMessage(), [], 422);
            }
            error_log("[S.I.G.S.M. $contexto] " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            self::json(false, 'No se pudo completar la operación. Intente nuevamente.', [], 500);
        });
    }

    /** Ruta interna segura para "volver" después del login (solo rutas relativas del propio sitio). */
    public static function rutaInternaSegura(?string $ruta): ?string
    {
        if ($ruta === null || $ruta === '' || strlen($ruta) > 300) {
            return null;
        }
        if (!preg_match('#^/[A-Za-z0-9%/_.\-?=&]*$#', $ruta) || str_starts_with($ruta, '//') || str_contains($ruta, '..')) {
            return null;
        }
        return $ruta;
    }
}

/** Escape para HTML. */
function esc(mixed $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}
