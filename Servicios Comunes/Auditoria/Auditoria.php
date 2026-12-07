<?php
/*
 * Registro de auditoría de solo inserción.
 * - Se invoca DENTRO de la misma transacción que la operación auditada (si la hay):
 *   no queda operación sin registro ni registro sin operación.
 * - El usuario de BD de la aplicación solo tiene SELECT/INSERT sobre `auditoria`.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Conexion BD/conexion.php';
require_once __DIR__ . '/../Seguridad/Http.php';

final class Auditoria
{
    /**
     * @param string      $accion    p. ej. "solicitud.aprobar", "auth.login.fallido"
     * @param string|null $entidad   tabla o concepto afectado
     * @param mixed       $idEntidad identificador del registro
     * @param array|null  $antes     valores previos relevantes
     * @param array|null  $despues   valores nuevos relevantes
     */
    public static function registrar(
        string $accion,
        ?string $entidad = null,
        mixed $idEntidad = null,
        ?array $antes = null,
        ?array $despues = null,
        ?string $motivo = null,
        string $resultado = 'ok',
        ?int $idUsuario = null,
        bool $sinOrigen = false   // 2.0.7: accesos anónimos de pacientes (QR): sin IP ni navegador
    ): void {
        $idUsuario ??= isset($_SESSION['id_usuario']) ? (int) $_SESSION['id_usuario'] : null;
        $sql = 'INSERT INTO auditoria (id_usuario, accion, entidad, id_entidad, antes, despues, motivo, resultado, ip, user_agent)
                VALUES (:u, :a, :e, :ie, :antes, :despues, :m, :r, :ip, :ua)';
        $consulta = Conexion::obtenerConexion()->prepare($sql);
        $consulta->bindValue(':u', $idUsuario, $idUsuario === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $consulta->bindValue(':a', mb_substr($accion, 0, 80));
        $consulta->bindValue(':e', $entidad);
        $consulta->bindValue(':ie', $idEntidad === null ? null : mb_substr((string) $idEntidad, 0, 40));
        $consulta->bindValue(':antes', $antes === null ? null : json_encode($antes, JSON_UNESCAPED_UNICODE));
        $consulta->bindValue(':despues', $despues === null ? null : json_encode($despues, JSON_UNESCAPED_UNICODE));
        $consulta->bindValue(':m', $motivo === null ? null : mb_substr($motivo, 0, 500));
        $consulta->bindValue(':r', $resultado);
        $consulta->bindValue(':ip', $sinOrigen ? null : (PHP_SAPI === 'cli' ? 'cli' : Http::ipCliente()));
        $consulta->bindValue(':ua', $sinOrigen ? null : (mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null));
        $consulta->execute();
    }

    /** Variante que nunca interrumpe el flujo (para eventos de denegación o de seguridad). */
    public static function registrarSeguro(string $accion, ?string $entidad = null, mixed $id = null, ?string $motivo = null, string $resultado = 'denegado', ?int $idUsuario = null): void
    {
        try {
            self::registrar($accion, $entidad, $id, null, null, $motivo, $resultado, $idUsuario);
        } catch (Throwable $e) {
            error_log('[S.I.G.S.M. auditoría] no se pudo registrar ' . $accion . ': ' . $e->getMessage());
        }
    }
}
