<?php
/*
 * Traslados: ciclo OPERATIVO (Por asignar → Asignado → En curso → Finalizado | Cancelado).
 * Un traslado existe solo para solicitudes APROBADAS (ver SolicitudModelo::aprobar).
 *
 * Asignación sin conflictos (todo en una transacción):
 *   1. bloqueo del traslado;
 *   2. bloqueo del VEHÍCULO (mutex de su agenda) y verificación de reservas e indisponibilidades;
 *   3. bloqueo de las filas de chofer y acompañante (en orden de id, evita interbloqueos)
 *      y verificación de que no estén en otro traslado activo superpuesto;
 *   4. liberación de la reserva anterior y creación de la nueva.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Conexion BD/conexion.php';
require_once __DIR__ . '/../../Servicios Comunes/Seguridad/Http.php';
require_once __DIR__ . '/../../Servicios Comunes/Configuracion/Fechas.php';
require_once __DIR__ . '/../../Servicios Comunes/Auditoria/Auditoria.php';
require_once __DIR__ . '/../../Servicios Comunes/Configuracion/Parametros.php';
require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/usuarioModelo.php';
require_once __DIR__ . '/../../Modulo Flota/Modelo/FlotaModelo.php';
require_once __DIR__ . '/SolicitudModelo.php';

class TrasladoModelo
{
    public const POR_ASIGNAR = 'POR_ASIGNAR';
    public const ASIGNADO = 'ASIGNADO';
    public const EN_CURSO = 'EN_CURSO';
    public const FINALIZADO = 'FINALIZADO';
    public const CANCELADO = 'CANCELADO';

    private PDO $pdo;
    private SolicitudModelo $solicitudes;
    private FlotaModelo $flota;

    public function __construct()
    {
        $this->pdo = Conexion::obtenerConexion();
        $this->solicitudes = new SolicitudModelo();
        $this->flota = new FlotaModelo();
    }

    public static function codigo(int $idTraslado): string
    {
        return sprintf('TR-%05d', $idTraslado);
    }

    public function estados(): array
    {
        return $this->pdo->query('SELECT codigo, nombre FROM estado_traslado ORDER BY orden')->fetchAll();
    }

    /**
     * Traslados para planificación/ejecución.
     * $condicion: alcance ya armado (p. ej. personal: chofer o acompañante = yo).
     */
    /** WHERE común de listado y conteo de traslados. */
    private function condicionesListado(string $condicion, array &$parametros, array $f): string
    {
        $where = [$condicion];
        if (!empty($f['estado'])) {
            $where[] = 'et.codigo = :f_estado';
            $parametros[':f_estado'] = $f['estado'];
        } elseif (empty($f['todos'])) {
            $where[] = "et.codigo IN ('POR_ASIGNAR','ASIGNADO','EN_CURSO')";
        }
        if (!empty($f['desde'])) {
            $where[] = 't.hora_prevista >= :f_desde';
            $parametros[':f_desde'] = $f['desde'] . ' 00:00:00';
        }
        if (!empty($f['hasta'])) {
            $where[] = 't.hora_prevista < DATE_ADD(:f_hasta, INTERVAL 1 DAY)';
            $parametros[':f_hasta'] = $f['hasta'];
        }
        return implode(' AND ', $where);
    }

    /** Cantidad de traslados del listado (misma condición y filtros). */
    public function contarListado(string $condicion, array $parametros, array $f = []): int
    {
        $w = $this->condicionesListado($condicion, $parametros, $f);
        $c = $this->pdo->prepare("SELECT COUNT(*) FROM traslado t
                                   INNER JOIN estado_traslado et ON et.id_estado = t.id_estado_actual
                                   INNER JOIN solicitud_traslado s ON s.id_solicitud = t.id_solicitud
                                  WHERE $w");
        $c->execute($parametros);
        return (int) $c->fetchColumn();
    }

    /** Listado paginado EN SQL (LIMIT/OFFSET). */
    public function listar(string $condicion, array $parametros, array $f = [], int $limite = 500, int $offset = 0): array
    {
        $where = [$this->condicionesListado($condicion, $parametros, $f)];
        $sql = "SELECT t.id_traslado, t.id_solicitud, t.hora_prevista, t.hora_fin_estimada, t.hora_real, t.hora_retorno,
                       t.id_vehiculo, t.id_chofer, t.id_enfermero, t.observaciones,
                       et.codigo AS estado_codigo, et.nombre AS estado_nombre,
                       s.id_tipo_elemento, s.contiene_confidencial, s.nombre_fecha_especial, s.con_retorno, s.id_usuario_solicita, s.id_area_solicitante,
                       tt.nombre AS tipo_nombre, tt.codigo AS tipo_codigo, pr.nombre AS prioridad_nombre, pr.color AS prioridad_color, pr.nivel AS prioridad_nivel,
                       te.nombre AS elemento, uo.nombre AS origen, ud.nombre AS destino,
                       v.matricula, v.identificador_interno, tv.nombre AS tipo_vehiculo,
                       CONCAT(uc.nombre, ' ', uc.apellido) AS chofer, CONCAT(ua.nombre, ' ', ua.apellido) AS acompanante,
                       a.nombre AS area_nombre
                  FROM traslado t
                  INNER JOIN estado_traslado et ON et.id_estado = t.id_estado_actual
                  INNER JOIN solicitud_traslado s ON s.id_solicitud = t.id_solicitud
                  INNER JOIN tipo_traslado tt ON tt.id_tipo_traslado = s.id_tipo_traslado
                  INNER JOIN prioridad pr ON pr.id_prioridad = s.id_prioridad
                  INNER JOIN ubicacion uo ON uo.id_ubicacion = s.id_origen
                  INNER JOIN ubicacion ud ON ud.id_ubicacion = s.id_destino
                  LEFT JOIN area a ON a.id_area = s.id_area_solicitante
                  LEFT JOIN tipo_elemento te ON te.id_tipo_elemento = s.id_tipo_elemento
                  LEFT JOIN vehiculo v ON v.id_vehiculo = t.id_vehiculo
                  LEFT JOIN tipo_vehiculo tv ON tv.id_tipo_vehiculo = v.id_tipo_vehiculo
                  LEFT JOIN usuario uc ON uc.id_usuario = t.id_chofer
                  LEFT JOIN usuario ua ON ua.id_usuario = t.id_enfermero
                 WHERE " . implode(' AND ', $where) . '
                 ORDER BY t.hora_prevista ASC, pr.nivel DESC, t.id_traslado ASC
                 LIMIT ' . max(1, min(500, $limite)) . ' OFFSET ' . max(0, $offset);
        $c = $this->pdo->prepare($sql);
        $c->execute($parametros);
        return $c->fetchAll();
    }

    /** Resumen para las tarjetas (conteo por estado del traslado, según alcance). */
    public function contarPorEstado(string $condicion, array $parametros): array
    {
        $c = $this->pdo->prepare(
            "SELECT et.codigo, COUNT(*) AS n FROM traslado t
               INNER JOIN estado_traslado et ON et.id_estado = t.id_estado_actual
               INNER JOIN solicitud_traslado s ON s.id_solicitud = t.id_solicitud
              WHERE $condicion GROUP BY et.codigo"
        );
        $c->execute($parametros);
        $res = [];
        foreach ($c->fetchAll() as $f) {
            $res[$f['codigo']] = (int) $f['n'];
        }
        return $res;
    }

    /** Bloquea y devuelve el traslado (solo la fila de traslado queda bloqueada). */
    private function bloquear(int $idTraslado): array
    {
        $this->pdo->prepare('SELECT id_traslado FROM traslado WHERE id_traslado = :t FOR UPDATE')->execute([':t' => $idTraslado]);
        $c = $this->pdo->prepare(
            'SELECT t.*, et.codigo AS estado_codigo, s.id_tipo_elemento, s.contiene_confidencial, s.id_usuario_solicita,
                    s.id_area_solicitante, tt.codigo AS tipo_codigo
               FROM traslado t
               INNER JOIN estado_traslado et ON et.id_estado = t.id_estado_actual
               INNER JOIN solicitud_traslado s ON s.id_solicitud = t.id_solicitud
               INNER JOIN tipo_traslado tt ON tt.id_tipo_traslado = s.id_tipo_traslado
              WHERE t.id_traslado = :t'
        );
        $c->execute([':t' => $idTraslado]);
        $t = $c->fetch();
        if ($t === false) {
            throw new ReglaDeNegocioException('El traslado no existe.');
        }
        return $t;
    }

    /** Datos mínimos de un traslado para verificar alcance (sin bloquear). */
    public function datosAlcance(int $idTraslado): array|false
    {
        $c = $this->pdo->prepare(
            'SELECT t.id_traslado, t.id_chofer, t.id_enfermero, s.id_usuario_solicita, s.id_area_solicitante
               FROM traslado t INNER JOIN solicitud_traslado s ON s.id_solicitud = t.id_solicitud WHERE t.id_traslado = :t'
        );
        $c->execute([':t' => $idTraslado]);
        return $c->fetch();
    }

    private function idEstado(string $codigo): int
    {
        $c = $this->pdo->prepare('SELECT id_estado FROM estado_traslado WHERE codigo = :c');
        $c->execute([':c' => $codigo]);
        $id = $c->fetchColumn();
        if ($id === false) {
            throw new RuntimeException("Falta el estado de traslado $codigo.");
        }
        return (int) $id;
    }

    private function cambiarEstado(array $t, string $nuevo, int $idUsuario, ?string $obs): void
    {
        $this->pdo->prepare('UPDATE traslado SET id_estado_actual = :e WHERE id_traslado = :t')->execute([':e' => $this->idEstado($nuevo), ':t' => (int) $t['id_traslado']]);
        $this->solicitudes->registrarHistorial((int) $t['id_solicitud'], (int) $t['id_traslado'], $t['estado_codigo'], null, $nuevo, $idUsuario, $obs);
    }

    // ------------------------------------------------------------------
    // Asignación
    // ------------------------------------------------------------------

    /**
     * Asigna (o reasigna) unidad, chofer y acompañante para una franja.
     * @return array{estado:string}
     */
    public function asignar(int $idTraslado, int $idVehiculo, int $idChofer, ?int $idAcompanante, DateTimeImmutable $inicio, DateTimeImmutable $fin, int $idUsuario, ?string $obs): array
    {
        if ($fin <= $inicio) {
            throw new ReglaDeNegocioException('La hora de fin estimada debe ser posterior a la de inicio.');
        }
        if (($e = Fechas::errorFranja($inicio, $fin, 72)) !== null) {
            throw new ReglaDeNegocioException($e);
        }
        if ($fin->getTimestamp() - $inicio->getTimestamp() > 24 * 3600) {
            throw new ReglaDeNegocioException('La franja de un traslado no puede superar 24 horas.');
        }
        if ($idAcompanante === null && Parametros::booleano('traslados.exigir_acompanante')) {
            throw new ReglaDeNegocioException('Debe asignar un acompañante: la configuración vigente indica que el chofer no viaja solo.');
        }
        if ($idAcompanante !== null && $idAcompanante === $idChofer) {
            throw new ReglaDeNegocioException('El chofer y el acompañante deben ser personas distintas.');
        }
        $usuarios = new UsuarioModelo();
        foreach (array_filter([$idChofer, $idAcompanante]) as $idPersona) {
            if (!$usuarios->tienePermisoVigente($idPersona, 'traslados.ejecucion.operar')) {
                throw new ReglaDeNegocioException('Solo se puede asignar personal con el rol «Personal de traslado» vigente.');
            }
        }
        $ini = $inicio->format('Y-m-d H:i:s');
        $finTxt = $fin->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            $t = $this->bloquear($idTraslado);
            if (!in_array($t['estado_codigo'], [self::POR_ASIGNAR, self::ASIGNADO], true)) {
                throw new ReglaDeNegocioException('Solo se pueden asignar traslados «Por asignar» o reasignar los «Asignado».');
            }

            // Vehículo: mutex + verificación de agenda
            $vehiculo = $this->flota->bloquear($idVehiculo);
            $this->flota->verificarDisponible($vehiculo, $ini, $finTxt, $t['id_tipo_elemento'] === null ? null : (int) $t['id_tipo_elemento'], $idTraslado);

            // Personal: bloqueo en orden de id y verificación de superposición
            $personas = array_values(array_unique(array_filter([$idChofer, $idAcompanante])));
            sort($personas);
            foreach ($personas as $idPersona) {
                $this->pdo->prepare('SELECT id_usuario FROM usuario WHERE id_usuario = :u AND activo = 1 FOR UPDATE')->execute([':u' => $idPersona]);
                $choque = $this->pdo->prepare(
                    "SELECT t.id_traslado FROM traslado t INNER JOIN estado_traslado e ON e.id_estado = t.id_estado_actual
                      WHERE e.codigo IN ('ASIGNADO','EN_CURSO') AND t.id_traslado <> :x
                        AND (t.id_chofer = :p1 OR t.id_enfermero = :p2)
                        AND t.hora_prevista < :fin AND t.hora_fin_estimada > :ini LIMIT 1 FOR SHARE"
                );
                $choque->execute([':x' => $idTraslado, ':p1' => $idPersona, ':p2' => $idPersona, ':fin' => $finTxt, ':ini' => $ini]);
                if (($otro = $choque->fetchColumn()) !== false) {
                    $nombre = $this->pdo->prepare("SELECT CONCAT(nombre, ' ', apellido) FROM usuario WHERE id_usuario = :u");
                    $nombre->execute([':u' => $idPersona]);
                    throw new ReglaDeNegocioException(sprintf('%s ya tiene asignado %s en esa franja horaria.', $nombre->fetchColumn(), self::codigo((int) $otro)));
                }
            }

            $antes = ['id_vehiculo' => $t['id_vehiculo'], 'id_chofer' => $t['id_chofer'], 'id_enfermero' => $t['id_enfermero'], 'hora_prevista' => $t['hora_prevista'], 'hora_fin_estimada' => $t['hora_fin_estimada']];

            $this->pdo->prepare("UPDATE reserva_vehiculo SET estado = 'liberada', liberado_por = :u, fecha_liberacion = NOW() WHERE id_traslado = :t AND estado = 'activa'")
                ->execute([':u' => $idUsuario, ':t' => $idTraslado]);
            $this->pdo->prepare("INSERT INTO reserva_vehiculo (id_vehiculo, id_traslado, inicio, fin, estado, creado_por) VALUES (:v, :t, :i, :f, 'activa', :u)")
                ->execute([':v' => $idVehiculo, ':t' => $idTraslado, ':i' => $ini, ':f' => $finTxt, ':u' => $idUsuario]);
            $this->pdo->prepare(
                'UPDATE traslado SET id_vehiculo = :v, id_chofer = :c, id_enfermero = :a, hora_prevista = :i, hora_fin_estimada = :f,
                        observaciones = COALESCE(:o, observaciones) WHERE id_traslado = :t'
            )->execute([':v' => $idVehiculo, ':c' => $idChofer, ':a' => $idAcompanante, ':i' => $ini, ':f' => $finTxt, ':o' => $obs, ':t' => $idTraslado]);

            $texto = sprintf('Unidad %s, franja %s–%s', $vehiculo['matricula'], $inicio->format('d/m H:i'), $fin->format('H:i'));
            if ($t['estado_codigo'] === self::POR_ASIGNAR) {
                $this->cambiarEstado($t, self::ASIGNADO, $idUsuario, $texto . ($obs ? ". $obs" : ''));
            } else {
                $this->solicitudes->registrarHistorial((int) $t['id_solicitud'], $idTraslado, self::ASIGNADO, null, self::ASIGNADO, $idUsuario, 'Reasignación: ' . $texto . ($obs ? ". $obs" : ''));
            }
            $this->flota->registrarHistorialUso($idVehiculo, 'Reservada para ' . self::codigo($idTraslado) . ' (' . $inicio->format('d/m H:i') . '–' . $fin->format('H:i') . ')', $idUsuario);
            Auditoria::registrar('traslado.asignar', 'traslado', $idTraslado, $antes, [
                'id_vehiculo' => $idVehiculo, 'id_chofer' => $idChofer, 'id_enfermero' => $idAcompanante, 'hora_prevista' => $ini, 'hora_fin_estimada' => $finTxt,
            ], $obs);
            $this->pdo->commit();
            return ['estado' => self::ASIGNADO];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Quita la asignación: vuelve a "Por asignar" y libera la reserva. */
    public function desasignar(int $idTraslado, int $idUsuario, string $motivo): void
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 3) {
            throw new ReglaDeNegocioException('Indique el motivo.');
        }
        $this->pdo->beginTransaction();
        try {
            $t = $this->bloquear($idTraslado);
            if ($t['estado_codigo'] !== self::ASIGNADO) {
                throw new ReglaDeNegocioException('Solo se puede quitar la asignación de un traslado «Asignado».');
            }
            $this->pdo->prepare("UPDATE reserva_vehiculo SET estado = 'liberada', liberado_por = :u, fecha_liberacion = NOW() WHERE id_traslado = :t AND estado = 'activa'")
                ->execute([':u' => $idUsuario, ':t' => $idTraslado]);
            $this->pdo->prepare('UPDATE traslado SET id_vehiculo = NULL, id_chofer = NULL, id_enfermero = NULL WHERE id_traslado = :t')->execute([':t' => $idTraslado]);
            $this->cambiarEstado($t, self::POR_ASIGNAR, $idUsuario, 'Asignación liberada: ' . $motivo);
            Auditoria::registrar('traslado.desasignar', 'traslado', $idTraslado, ['id_vehiculo' => $t['id_vehiculo'], 'id_chofer' => $t['id_chofer'], 'id_enfermero' => $t['id_enfermero']], null, $motivo);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // ------------------------------------------------------------------
    // Ejecución
    // ------------------------------------------------------------------

    /** Inicia el traslado. Si $soloPropio, el usuario debe ser chofer o acompañante asignado. */
    public function iniciar(int $idTraslado, int $idUsuario, bool $soloPropio): void
    {
        $this->pdo->beginTransaction();
        try {
            $t = $this->bloquear($idTraslado);
            $this->verificarPersonal($t, $idUsuario, $soloPropio);
            if ($t['estado_codigo'] !== self::ASIGNADO) {
                throw new ReglaDeNegocioException('Solo se puede iniciar un traslado «Asignado».');
            }
            $this->pdo->prepare('UPDATE traslado SET hora_real = NOW() WHERE id_traslado = :t')->execute([':t' => $idTraslado]);
            $this->cambiarEstado($t, self::EN_CURSO, $idUsuario, 'Traslado iniciado');
            Auditoria::registrar('traslado.iniciar', 'traslado', $idTraslado, ['estado' => self::ASIGNADO], ['estado' => self::EN_CURSO]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Finaliza el traslado y registra la entrega.
     * La entrega (quién recibe) es OBLIGATORIA si hay documentación confidencial o el tipo es Documentación.
     */
    public function finalizar(int $idTraslado, int $idUsuario, bool $soloPropio, array $entrega): void
    {
        $this->pdo->beginTransaction();
        try {
            $t = $this->bloquear($idTraslado);
            $this->verificarPersonal($t, $idUsuario, $soloPropio);
            if ($t['estado_codigo'] !== self::EN_CURSO) {
                throw new ReglaDeNegocioException('Solo se puede finalizar un traslado «En curso».');
            }
            $receptor = trim((string) ($entrega['recibido_por_nombre'] ?? ''));
            $exigeEntrega = (bool) $t['contiene_confidencial'] || $t['tipo_codigo'] === 'DOCUMENTACION';
            if ($exigeEntrega && mb_strlen($receptor) < 3) {
                throw new ReglaDeNegocioException('Este traslado requiere registrar quién recibe (nombre completo).');
            }
            if ($receptor !== '') {
                $doc = preg_replace('/\D/', '', (string) ($entrega['recibido_por_documento'] ?? ''));
                if ($doc !== '' && !preg_match('/^\d{6,8}$/', $doc)) {
                    throw new ReglaDeNegocioException('El documento del receptor debe tener entre 6 y 8 dígitos.');
                }
                if ($t['contiene_confidencial'] && !isset($entrega['precinto_intacto'])) {
                    throw new ReglaDeNegocioException('Indique si el precinto o sobre llegó intacto.');
                }
                $this->pdo->prepare(
                    'INSERT INTO entrega (id_solicitud, id_traslado, entregado_por, recibido_por_nombre, recibido_por_documento, recibido_por_cargo, conforme, precinto_intacto, observacion)
                     VALUES (:s, :t, :u, :n, :d, :c, :conf, :p, :o)'
                )->execute([
                    ':s' => (int) $t['id_solicitud'], ':t' => $idTraslado, ':u' => $idUsuario,
                    ':n' => mb_substr($receptor, 0, 150), ':d' => $doc !== '' ? $doc : null,
                    ':c' => mb_substr(trim((string) ($entrega['recibido_por_cargo'] ?? '')), 0, 150) ?: null,
                    ':conf' => !empty($entrega['conforme']) ? 1 : 0,
                    ':p' => isset($entrega['precinto_intacto']) ? ((int) (bool) $entrega['precinto_intacto']) : null,
                    ':o' => mb_substr(trim((string) ($entrega['observacion'] ?? '')), 0, 500) ?: null,
                ]);
            }
            $this->pdo->prepare('UPDATE traslado SET hora_retorno = NOW() WHERE id_traslado = :t')->execute([':t' => $idTraslado]);
            $this->pdo->prepare("UPDATE reserva_vehiculo SET estado = 'cumplida', fin = GREATEST(inicio + INTERVAL 1 MINUTE, LEAST(fin, NOW())) WHERE id_traslado = :t AND estado = 'activa'")
                ->execute([':t' => $idTraslado]);
            $this->cambiarEstado($t, self::FINALIZADO, $idUsuario, $receptor !== '' ? 'Entregado a ' . $receptor : 'Traslado finalizado');
            Auditoria::registrar('traslado.finalizar', 'traslado', $idTraslado, ['estado' => self::EN_CURSO], ['estado' => self::FINALIZADO, 'entrega_registrada' => $receptor !== '']);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Cancela un traslado aprobado (no en curso ni finalizado). Libera la reserva. */
    public function cancelar(int $idTraslado, int $idUsuario, string $motivo): void
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5) {
            throw new ReglaDeNegocioException('Indique el motivo de la cancelación (al menos 5 caracteres).');
        }
        $this->pdo->beginTransaction();
        try {
            $t = $this->bloquear($idTraslado);
            if (!in_array($t['estado_codigo'], [self::POR_ASIGNAR, self::ASIGNADO], true)) {
                throw new ReglaDeNegocioException('Solo se pueden cancelar traslados «Por asignar» o «Asignado».');
            }
            $this->pdo->prepare("UPDATE reserva_vehiculo SET estado = 'liberada', liberado_por = :u, fecha_liberacion = NOW() WHERE id_traslado = :t AND estado = 'activa'")
                ->execute([':u' => $idUsuario, ':t' => $idTraslado]);
            $this->cambiarEstado($t, self::CANCELADO, $idUsuario, $motivo);
            Auditoria::registrar('traslado.cancelar', 'traslado', $idTraslado, ['estado' => $t['estado_codigo']], ['estado' => self::CANCELADO], $motivo);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    private function verificarPersonal(array $t, int $idUsuario, bool $soloPropio): void
    {
        if ($soloPropio && (int) $t['id_chofer'] !== $idUsuario && (int) $t['id_enfermero'] !== $idUsuario) {
            throw new ReglaDeNegocioException('Solo el personal asignado a este traslado puede operarlo.');
        }
    }
}
