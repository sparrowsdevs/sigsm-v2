<?php
/*
 * 2.0.8 — Estado de la instalación institucional (asistente de primera configuración).
 *
 * Una instalación limpia la deja en «pendiente» el script de consola database/instalacion.php
 * (preparar-institucional), que además genera un CÓDIGO DE INSTALACIÓN de un solo uso y guarda
 * solo su hash. El asistente web exige ese código: quien no tiene acceso al equipo donde se
 * instaló el sistema no puede apropiarse de la instalación aunque llegue antes al navegador.
 *
 * Las instalaciones existentes no tienen la clave sistema.instalacion_estado: para ellas
 * pendiente() es falso y el asistente no existe (compatibilidad total con 2.0.7 y anteriores).
 */
declare(strict_types=1);

require_once __DIR__ . '/../Conexion BD/conexion.php';

final class EstadoInstalacion
{
    public const ESTADO = 'sistema.instalacion_estado';
    public const CODIGO = 'sistema.instalacion_codigo';
    public const INTENTOS = 'sistema.instalacion_intentos';
    public const BLOQUEO = 'sistema.instalacion_bloqueo_hasta';
    public const MAX_INTENTOS = 5;
    public const MINUTOS_BLOQUEO = 15;
    public const VIGENCIA_VERIFICACION = 3600; // segundos que dura la verificación del código en la sesión

    /** true solo si la base fue preparada como instalación limpia y todavía no se completó el asistente. */
    public static function pendiente(): bool
    {
        try {
            $c = Conexion::obtenerConexion()->prepare('SELECT valor FROM configuracion WHERE clave = :c');
            $c->execute([':c' => self::ESTADO]);
            return $c->fetchColumn() === 'pendiente';
        } catch (Throwable $e) {
            error_log('[S.I.G.S.M.] No se pudo leer el estado de instalación: ' . $e->getMessage());
            return false;
        }
    }

    public static function valor(string $clave): ?string
    {
        $c = Conexion::obtenerConexion()->prepare('SELECT valor FROM configuracion WHERE clave = :c');
        $c->execute([':c' => $clave]);
        $v = $c->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public static function guardar(string $clave, string $valor, string $tipo = 'texto', ?string $descripcion = null): void
    {
        Conexion::obtenerConexion()->prepare(
            'INSERT INTO configuracion (clave, valor, tipo, descripcion, fecha_actualizacion) VALUES (:c, :v, :t, :d, NOW())
             ON DUPLICATE KEY UPDATE valor = VALUES(valor), fecha_actualizacion = NOW()'
        )->execute([':c' => $clave, ':v' => $valor, ':t' => $tipo, ':d' => $descripcion]);
    }

    /** Minutos restantes de bloqueo por intentos fallidos (0 = sin bloqueo). */
    public static function minutosBloqueo(): int
    {
        $hasta = self::valor(self::BLOQUEO);
        if ($hasta === null || $hasta === '' || strtotime($hasta) <= time()) {
            return 0;
        }
        return (int) ceil((strtotime($hasta) - time()) / 60);
    }

    /**
     * Verifica el código de instalación con límite de intentos. Devuelve [ok, mensaje].
     * @return array{0:bool,1:string}
     */
    public static function verificarCodigo(string $codigo): array
    {
        $bloqueo = self::minutosBloqueo();
        if ($bloqueo > 0) {
            return [false, "Demasiados intentos fallidos. Espere $bloqueo minuto(s) y vuelva a intentar."];
        }
        $hash = self::valor(self::CODIGO) ?? '';
        $normalizado = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
        if ($hash !== '' && $normalizado !== '' && password_verify($normalizado, $hash)) {
            self::guardar(self::INTENTOS, '0', 'entero');
            return [true, 'Código verificado.'];
        }
        $intentos = (int) (self::valor(self::INTENTOS) ?? '0') + 1;
        self::guardar(self::INTENTOS, (string) $intentos, 'entero');
        if ($intentos >= self::MAX_INTENTOS) {
            self::guardar(self::BLOQUEO, date('Y-m-d H:i:s', time() + self::MINUTOS_BLOQUEO * 60));
            self::guardar(self::INTENTOS, '0', 'entero');
            return [false, 'Código incorrecto. Se alcanzó el máximo de intentos: el asistente queda bloqueado ' . self::MINUTOS_BLOQUEO . ' minutos.'];
        }
        return [false, 'Código incorrecto. Le quedan ' . (self::MAX_INTENTOS - $intentos) . ' intento(s).'];
    }

    /** La sesión actual verificó el código hace menos de una hora. */
    public static function sesionVerificada(): bool
    {
        return isset($_SESSION['instalacion_verificada']) && time() - (int) $_SESSION['instalacion_verificada'] < self::VIGENCIA_VERIFICACION;
    }
}
