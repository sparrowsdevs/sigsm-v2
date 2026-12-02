<?php
/*
 * Parámetros configurables desde Administración (tabla `configuracion`).
 * Valores por defecto seguros si la clave no existe.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Conexion BD/conexion.php';

final class Parametros
{
    private static ?array $cache = null;

    private const POR_DEFECTO = [
        'traslados.duracion_estimada_min' => '90',
        'traslados.exigir_acompanante' => '1',
        'encuestas.umbral_minimo' => '5',
        'seguridad.sesion_inactividad_min' => '30',
        'seguridad.login_max_intentos' => '5',
        'seguridad.login_bloqueo_min' => '15',
        'seguridad.contrasena_min' => '10',
        'sistema.fecha_inicio' => '2025-01-01',
    ];

    public static function texto(string $clave): string
    {
        if (self::$cache === null) {
            self::$cache = [];
            try {
                foreach (Conexion::obtenerConexion()->query('SELECT clave, valor FROM configuracion') as $fila) {
                    self::$cache[$fila['clave']] = $fila['valor'];
                }
            } catch (PDOException $e) {
                error_log('[S.I.G.S.M.] No se pudo leer configuracion: ' . $e->getMessage());
            }
        }
        return self::$cache[$clave] ?? self::POR_DEFECTO[$clave] ?? '';
    }

    public static function entero(string $clave): int
    {
        return (int) self::texto($clave);
    }

    public static function booleano(string $clave): bool
    {
        return self::texto($clave) === '1';
    }

    public static function limpiarCache(): void
    {
        self::$cache = null;
    }
}
