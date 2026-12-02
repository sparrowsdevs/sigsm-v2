<?php
/*
 * Flota: unidades, estado operativo, limpieza, indisponibilidades, agenda e historial.
 *
 * "Reservado" / "En uso" NO se guardan: se derivan de reserva_vehiculo (reserva activa).
 * La verificación de disponibilidad se hace con la fila del VEHÍCULO bloqueada
 * (SELECT ... FOR UPDATE) dentro de la transacción de asignación: dos asignaciones
 * simultáneas de la misma unidad se serializan y la segunda ve la reserva de la primera.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Conexion BD/conexion.php';
require_once __DIR__ . '/../../Servicios Comunes/Seguridad/Http.php';
require_once __DIR__ . '/../../Servicios Comunes/Configuracion/Fechas.php';
require_once __DIR__ . '/../../Servicios Comunes/Auditoria/Auditoria.php';

class FlotaModelo
{
    public const LIMPIEZA = ['limpio' => 'Limpio', 'pendiente' => 'Limpieza pendiente', 'en_desinfeccion' => 'En desinfección'];
    public const MOTIVOS_INDISP = ['mantenimiento' => 'Mantenimiento', 'limpieza' => 'Limpieza / desinfección', 'fuera_de_horario' => 'Fuera de horario de servicio', 'otro' => 'Otro'];

    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Conexion::obtenerConexion();
    }

    public function tiposVehiculo(): array
    {
        return $this->pdo->query('SELECT id_tipo_vehiculo, nombre FROM tipo_vehiculo ORDER BY nombre')->fetchAll();
    }

    public function estadosOperativos(): array
    {
        return $this->pdo->query('SELECT id_estado_operativo, codigo, nombre, permite_asignacion FROM vehiculo_estado_operativo ORDER BY orden')->fetchAll();
    }

    /** Unidades con su estado actual derivado (en uso ahora, próxima reserva, indisponibilidad vigente). */
    public function listar(bool $incluirInactivas = true): array
    {
        $sql = "SELECT v.id_vehiculo, v.identificador_interno, v.matricula, v.id_tipo_vehiculo, tv.nombre AS tipo,
                       v.id_estado_operativo, eo.codigo AS estado_codigo, eo.nombre AS estado_nombre, eo.permite_asignacion,
                       v.estado_limpieza, v.observaciones, v.activo, v.fecha_actualizacion,
                       CONCAT(ua.nombre, ' ', ua.apellido) AS actualizado_por,
                       (SELECT r.id_traslado FROM reserva_vehiculo r
                         WHERE r.id_vehiculo = v.id_vehiculo AND r.estado = 'activa' AND r.inicio <= NOW() AND r.fin > NOW()
                         ORDER BY r.inicio LIMIT 1) AS traslado_actual,
                       (SELECT CONCAT(DATE_FORMAT(r.inicio, '%d/%m %H:%i'), '–', DATE_FORMAT(r.fin, '%H:%i'))
                          FROM reserva_vehiculo r
                         WHERE r.id_vehiculo = v.id_vehiculo AND r.estado = 'activa' AND r.inicio > NOW()
                         ORDER BY r.inicio LIMIT 1) AS proxima_reserva,
                       (SELECT CONCAT(i.motivo, '|', DATE_FORMAT(i.fin, '%d/%m %H:%i'))
                          FROM vehiculo_indisponibilidad i
                         WHERE i.id_vehiculo = v.id_vehiculo AND i.activa = 1 AND i.inicio <= NOW() AND i.fin > NOW()
                         ORDER BY i.fin DESC LIMIT 1) AS indisponible_ahora,
                       (SELECT GROUP_CONCAT(c.id_tipo_elemento) FROM compatibilidad c WHERE c.id_tipo_vehiculo = v.id_tipo_vehiculo) AS compatibles
                  FROM vehiculo v
                  INNER JOIN tipo_vehiculo tv ON tv.id_tipo_vehiculo = v.id_tipo_vehiculo
                  INNER JOIN vehiculo_estado_operativo eo ON eo.id_estado_operativo = v.id_estado_operativo
                  LEFT JOIN usuario ua ON ua.id_usuario = v.actualizado_por"
            . ($incluirInactivas ? '' : ' WHERE v.activo = 1')
            . ' ORDER BY v.activo DESC, COALESCE(v.identificador_interno, v.matricula)';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function buscar(int $idVehiculo): array|false
    {
        $c = $this->pdo->prepare(
            'SELECT v.*, eo.codigo AS estado_codigo, eo.nombre AS estado_nombre, eo.permite_asignacion, tv.nombre AS tipo
               FROM vehiculo v
               INNER JOIN vehiculo_estado_operativo eo ON eo.id_estado_operativo = v.id_estado_operativo
               INNER JOIN tipo_vehiculo tv ON tv.id_tipo_vehiculo = v.id_tipo_vehiculo
              WHERE v.id_vehiculo = :v'
        );
        $c->execute([':v' => $idVehiculo]);
        return $c->fetch();
    }

    /** Situación visible de una unidad (derivada; no se guarda). */
    public static function situacion(array $v): array
    {
        if (!$v['activo']) {
            return ['Dada de baja', 'badge-gray', 'bg-gray'];
        }
        if (!$v['permite_asignacion']) {
            return [$v['estado_nombre'], 'badge-error', 'bg-error'];
        }
        if (!empty($v['indisponible_ahora'])) {
            return ['No disponible (franja)', 'badge-warning', 'bg-warning'];
        }
        if (!empty($v['traslado_actual'])) {
            return ['Reservada / en uso', 'badge-blue', 'bg-blue'];
        }
        return ['Disponible', 'badge-success', 'bg-success'];
    }

    // ------------------------------------------------------------------
    // Administración de unidades
    // ------------------------------------------------------------------

    private function validarDatos(array $d): array
    {
        $matricula = mb_strtoupper(trim(preg_replace('/\s+/', ' ', (string) ($d['matricula'] ?? ''))));
        if (!preg_match('/^[A-Z0-9][A-Z0-9 -]{2,14}$/', $matricula) || !preg_match('/\d/', $matricula)) {
            throw new ReglaDeNegocioException('La matrícula debe tener entre 3 y 15 caracteres (letras, números, espacio o guion) e incluir un número.');
        }
        $ident = trim((string) ($d['identificador_interno'] ?? ''));
        if ($ident !== '' && !preg_match('/^[\p{L}0-9 #.\-]{1,30}$/u', $ident)) {
            throw new ReglaDeNegocioException('El identificador interno admite hasta 30 letras, números, espacio, # . o -.');
        }
        $tipo = (int) ($d['id_tipo_vehiculo'] ?? 0);
        $c = $this->pdo->prepare('SELECT COUNT(*) FROM tipo_vehiculo WHERE id_tipo_vehiculo = :t');
        $c->execute([':t' => $tipo]);
        if ((int) $c->fetchColumn() === 0) {
            throw new ReglaDeNegocioException('Seleccione un tipo de vehículo válido.');
        }
        $obs = trim((string) ($d['observaciones'] ?? ''));
        if (mb_strlen($obs) > 500) {
            throw new ReglaDeNegocioException('Las observaciones no pueden superar 500 caracteres.');
        }
        return ['matricula' => $matricula, 'identificador_interno' => $ident !== '' ? $ident : null, 'id_tipo_vehiculo' => $tipo, 'observaciones' => $obs !== '' ? $obs : null];
    }

    private function verificarDuplicados(array $d, ?int $excluir): void
    {
        $c = $this->pdo->prepare(
            "SELECT matricula, identificador_interno FROM vehiculo
              WHERE (REPLACE(REPLACE(UPPER(matricula), '-', ''), ' ', '') = :m
                     OR (:i1 IS NOT NULL AND identificador_interno = :i2))
                AND id_vehiculo <> :x"
        );
        $c->execute([':m' => str_replace(['-', ' '], '', $d['matricula']), ':i1' => $d['identificador_interno'], ':i2' => $d['identificador_interno'], ':x' => $excluir ?? 0]);
        if ($c->fetch() !== false) {
            throw new ReglaDeNegocioException('Ya existe una unidad con esa matrícula o identificador interno.');
        }
    }

    public function crear(array $d, int $idUsuario): int
    {
        $d = $this->validarDatos($d);
        $this->pdo->beginTransaction();
        try {
            $this->verificarDuplicados($d, null);
            $estado = (int) $this->pdo->query("SELECT id_estado_operativo FROM vehiculo_estado_operativo WHERE codigo = 'DISPONIBLE'")->fetchColumn();
            $this->pdo->prepare(
                'INSERT INTO vehiculo (identificador_interno, matricula, id_tipo_vehiculo, id_estado_operativo, estado_limpieza, observaciones, activo, fecha_actualizacion, actualizado_por)
                 VALUES (:i, :m, :t, :e, \'limpio\', :o, 1, NOW(), :u)'
            )->execute([':i' => $d['identificador_interno'], ':m' => $d['matricula'], ':t' => $d['id_tipo_vehiculo'], ':e' => $estado, ':o' => $d['observaciones'], ':u' => $idUsuario]);
            $id = (int) $this->pdo->lastInsertId();
            $this->historial($id, 'alta', null, $d['matricula'], 'Alta de la unidad', $idUsuario);
            Auditoria::registrar('flota.vehiculo.crear', 'vehiculo', $id, null, $d);
            $this->pdo->commit();
            return $id;
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            if ($e->getCode() === '23000') {
                throw new ReglaDeNegocioException('Ya existe una unidad con esa matrícula o identificador interno.');
            }
            throw $e;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function actualizar(int $idVehiculo, array $d, bool $activo, int $idUsuario): void
    {
        $d = $this->validarDatos($d);
        $this->pdo->beginTransaction();
        try {
            $antes = $this->bloquear($idVehiculo);
            $this->verificarDuplicados($d, $idVehiculo);
            if (!$activo && $antes['activo'] && $this->tieneReservasFuturas($idVehiculo)) {
                throw new ReglaDeNegocioException('La unidad tiene reservas activas o futuras. Reasigne esos traslados antes de darla de baja.');
            }
            $this->pdo->prepare(
                'UPDATE vehiculo SET identificador_interno = :i, matricula = :m, id_tipo_vehiculo = :t, observaciones = :o, activo = :a,
                        fecha_actualizacion = NOW(), actualizado_por = :u WHERE id_vehiculo = :v'
            )->execute([':i' => $d['identificador_interno'], ':m' => $d['matricula'], ':t' => $d['id_tipo_vehiculo'], ':o' => $d['observaciones'], ':a' => $activo ? 1 : 0, ':u' => $idUsuario, ':v' => $idVehiculo]);
            foreach (['identificador_interno', 'matricula', 'id_tipo_vehiculo', 'observaciones'] as $campo) {
                if ((string) $antes[$campo] !== (string) $d[$campo]) {
                    $this->historial($idVehiculo, $campo, (string) $antes[$campo], (string) $d[$campo], null, $idUsuario);
                }
            }
            if ((bool) $antes['activo'] !== $activo) {
                $this->historial($idVehiculo, 'activo', $antes['activo'] ? 'Sí' : 'No', $activo ? 'Sí' : 'No', $activo ? 'Reactivada' : 'Dada de baja', $idUsuario);
            }
            Auditoria::registrar('flota.vehiculo.editar', 'vehiculo', $idVehiculo,
                array_intersect_key($antes, array_flip(['identificador_interno', 'matricula', 'id_tipo_vehiculo', 'observaciones', 'activo'])),
                $d + ['activo' => $activo]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function cambiarEstado(int $idVehiculo, int $idEstado, ?string $limpieza, string $observacion, int $idUsuario): void
    {
        $observacion = trim($observacion);
        if (mb_strlen($observacion) < 3 || mb_strlen($observacion) > 500) {
            throw new ReglaDeNegocioException('Indique el motivo u observación del cambio (3 a 500 caracteres).');
        }
        if ($limpieza !== null && !array_key_exists($limpieza, self::LIMPIEZA)) {
            throw new ReglaDeNegocioException('Estado de limpieza no válido.');
        }
        $this->pdo->beginTransaction();
        try {
            $antes = $this->bloquear($idVehiculo);
            $est = $this->pdo->prepare('SELECT * FROM vehiculo_estado_operativo WHERE id_estado_operativo = :e');
            $est->execute([':e' => $idEstado]);
            $nuevo = $est->fetch();
            if ($nuevo === false) {
                throw new ReglaDeNegocioException('Estado operativo no válido.');
            }
            $aviso = null;
            if (!$nuevo['permite_asignacion'] && $this->tieneReservasFuturas($idVehiculo)) {
                $aviso = ' La unidad tiene reservas activas: revise la planificación.';
            }
            $this->pdo->prepare(
                'UPDATE vehiculo SET id_estado_operativo = :e, estado_limpieza = COALESCE(:l, estado_limpieza),
                        fecha_actualizacion = NOW(), actualizado_por = :u WHERE id_vehiculo = :v'
            )->execute([':e' => $idEstado, ':l' => $limpieza, ':u' => $idUsuario, ':v' => $idVehiculo]);
            if ((int) $antes['id_estado_operativo'] !== $idEstado) {
                $this->historial($idVehiculo, 'estado_operativo', $antes['estado_nombre'], $nuevo['nombre'], $observacion . ($aviso ?? ''), $idUsuario);
            }
            if ($limpieza !== null && $limpieza !== $antes['estado_limpieza']) {
                $this->historial($idVehiculo, 'estado_limpieza', self::LIMPIEZA[$antes['estado_limpieza']], self::LIMPIEZA[$limpieza], $observacion, $idUsuario);
            }
            Auditoria::registrar('flota.vehiculo.estado', 'vehiculo', $idVehiculo,
                ['estado' => $antes['estado_codigo'], 'limpieza' => $antes['estado_limpieza']],
                ['estado' => $nuevo['codigo'], 'limpieza' => $limpieza ?? $antes['estado_limpieza']], $observacion);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Registra una franja de indisponibilidad (rechaza si choca con reservas activas). */
    public function registrarIndisponibilidad(int $idVehiculo, DateTimeImmutable $inicio, DateTimeImmutable $fin, string $motivo, ?string $observacion, int $idUsuario): int
    {
        if ($fin <= $inicio) {
            throw new ReglaDeNegocioException('El fin de la franja debe ser posterior al inicio.');
        }
        if (($e = Fechas::errorFranja($inicio, $fin, 24 * 366)) !== null) {
            throw new ReglaDeNegocioException($e);
        }
        if (!array_key_exists($motivo, self::MOTIVOS_INDISP)) {
            throw new ReglaDeNegocioException('Motivo no válido.');
        }
        $this->pdo->beginTransaction();
        try {
            $this->bloquear($idVehiculo);
            $choque = $this->pdo->prepare(
                "SELECT r.id_traslado FROM reserva_vehiculo r
                  WHERE r.id_vehiculo = :v AND r.estado = 'activa' AND r.inicio < :fin AND r.fin > :ini LIMIT 1 FOR SHARE"
            );
            $choque->execute([':v' => $idVehiculo, ':ini' => $inicio->format('Y-m-d H:i:s'), ':fin' => $fin->format('Y-m-d H:i:s')]);
            $tr = $choque->fetchColumn();
            if ($tr !== false) {
                throw new ReglaDeNegocioException(sprintf('La unidad tiene el traslado TR-%05d reservado en esa franja. Reasígnelo primero.', (int) $tr));
            }
            $this->pdo->prepare(
                'INSERT INTO vehiculo_indisponibilidad (id_vehiculo, inicio, fin, motivo, observacion, registrado_por) VALUES (:v, :i, :f, :m, :o, :u)'
            )->execute([':v' => $idVehiculo, ':i' => $inicio->format('Y-m-d H:i:s'), ':f' => $fin->format('Y-m-d H:i:s'), ':m' => $motivo, ':o' => $observacion ?: null, ':u' => $idUsuario]);
            $id = (int) $this->pdo->lastInsertId();
            $texto = self::MOTIVOS_INDISP[$motivo] . ': ' . $inicio->format('d/m/Y H:i') . ' a ' . $fin->format('d/m/Y H:i');
            $this->historial($idVehiculo, 'indisponibilidad', null, $texto, $observacion, $idUsuario);
            Auditoria::registrar('flota.indisponibilidad.crear', 'vehiculo', $idVehiculo, null, ['inicio' => $inicio->format('c'), 'fin' => $fin->format('c'), 'motivo' => $motivo], $observacion);
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function anularIndisponibilidad(int $idIndisp, int $idUsuario): void
    {
        $this->pdo->beginTransaction();
        try {
            $c = $this->pdo->prepare('SELECT * FROM vehiculo_indisponibilidad WHERE id_indisponibilidad = :i AND activa = 1 FOR UPDATE');
            $c->execute([':i' => $idIndisp]);
            $fila = $c->fetch();
            if ($fila === false) {
                throw new ReglaDeNegocioException('La franja no existe o ya fue anulada.');
            }
            $this->pdo->prepare('UPDATE vehiculo_indisponibilidad SET activa = 0 WHERE id_indisponibilidad = :i')->execute([':i' => $idIndisp]);
            $this->historial((int) $fila['id_vehiculo'], 'indisponibilidad', $fila['inicio'] . ' a ' . $fila['fin'], 'Anulada', null, $idUsuario);
            Auditoria::registrar('flota.indisponibilidad.anular', 'vehiculo', (int) $fila['id_vehiculo'], ['id_indisponibilidad' => $idIndisp], null);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // ------------------------------------------------------------------
    // Disponibilidad (usada por la asignación de traslados)
    // ------------------------------------------------------------------

    /** Bloquea la fila del vehículo hasta el fin de la transacción. */
    public function bloquear(int $idVehiculo): array
    {
        $this->pdo->prepare('SELECT id_vehiculo FROM vehiculo WHERE id_vehiculo = :v FOR UPDATE')->execute([':v' => $idVehiculo]);
        $v = $this->buscar($idVehiculo);
        if ($v === false) {
            throw new ReglaDeNegocioException('La unidad no existe.');
        }
        return $v;
    }

    /**
     * Verifica (con el vehículo YA bloqueado) que pueda usarse en [inicio, fin).
     * Las consultas usan lecturas con bloqueo (FOR SHARE): en REPEATABLE READ una lectura
     * normal usaría la foto tomada al inicio de la transacción y no vería una reserva
     * confirmada por otra transacción mientras esta esperaba el bloqueo del vehículo.
     * Lanza ReglaDeNegocioException con el motivo concreto si no puede.
     */
    public function verificarDisponible(array $v, string $inicio, string $fin, ?int $idTipoElemento, ?int $excluirTraslado): void
    {
        if (!$v['activo']) {
            throw new ReglaDeNegocioException("La unidad {$v['matricula']} está dada de baja.");
        }
        if (!$v['permite_asignacion']) {
            throw new ReglaDeNegocioException("La unidad {$v['matricula']} está «{$v['estado_nombre']}» y no puede asignarse.");
        }
        if ($idTipoElemento !== null) {
            $c = $this->pdo->prepare(
                "SELECT COUNT(*) FROM tipo_elemento te WHERE te.id_tipo_elemento = :e
                    AND (te.nombre = 'Ninguno' OR EXISTS (SELECT 1 FROM compatibilidad c WHERE c.id_tipo_vehiculo = :t AND c.id_tipo_elemento = :e2))"
            );
            $c->execute([':e' => $idTipoElemento, ':e2' => $idTipoElemento, ':t' => (int) $v['id_tipo_vehiculo']]);
            if ((int) $c->fetchColumn() === 0) {
                throw new ReglaDeNegocioException("La unidad {$v['matricula']} ({$v['tipo']}) no es compatible con el equipamiento requerido.");
            }
        }
        $r = $this->pdo->prepare(
            "SELECT id_traslado, DATE_FORMAT(inicio, '%d/%m %H:%i') AS ini, DATE_FORMAT(fin, '%H:%i') AS fin FROM reserva_vehiculo
              WHERE id_vehiculo = :v AND estado = 'activa' AND inicio < :fin AND fin > :ini AND id_traslado <> :x LIMIT 1 FOR SHARE"
        );
        $r->execute([':v' => (int) $v['id_vehiculo'], ':ini' => $inicio, ':fin' => $fin, ':x' => $excluirTraslado ?? 0]);
        if ($choque = $r->fetch()) {
            throw new ReglaDeNegocioException(sprintf('La unidad %s ya está reservada %s–%s para TR-%05d.', $v['matricula'], $choque['ini'], $choque['fin'], (int) $choque['id_traslado']));
        }
        $i = $this->pdo->prepare(
            "SELECT motivo, DATE_FORMAT(inicio, '%d/%m %H:%i') AS ini, DATE_FORMAT(fin, '%d/%m %H:%i') AS fin FROM vehiculo_indisponibilidad
              WHERE id_vehiculo = :v AND activa = 1 AND inicio < :fin AND fin > :ini LIMIT 1 FOR SHARE"
        );
        $i->execute([':v' => (int) $v['id_vehiculo'], ':ini' => $inicio, ':fin' => $fin]);
        if ($ind = $i->fetch()) {
            throw new ReglaDeNegocioException(sprintf('La unidad %s no está disponible de %s a %s (%s).', $v['matricula'], $ind['ini'], $ind['fin'], self::MOTIVOS_INDISP[$ind['motivo']] ?? $ind['motivo']));
        }
    }

    /** Unidades asignables en una franja (solo informativo para la interfaz; la garantía está en verificarDisponible). */
    public function disponiblesEn(string $inicio, string $fin, ?int $idTipoElemento, ?int $excluirTraslado): array
    {
        $resultado = [];
        foreach ($this->listar(false) as $v) {
            $v['permite_asignacion'] = (int) $v['permite_asignacion'];
            try {
                $this->verificarDisponible($v + ['activo' => 1], $inicio, $fin, $idTipoElemento, $excluirTraslado);
                $resultado[] = ['id_vehiculo' => (int) $v['id_vehiculo'], 'texto' => trim(($v['identificador_interno'] ? $v['identificador_interno'] . ' · ' : '') . $v['matricula'] . ' (' . $v['tipo'] . ')'), 'disponible' => true, 'motivo' => null];
            } catch (ReglaDeNegocioException $e) {
                $resultado[] = ['id_vehiculo' => (int) $v['id_vehiculo'], 'texto' => trim(($v['identificador_interno'] ? $v['identificador_interno'] . ' · ' : '') . $v['matricula'] . ' (' . $v['tipo'] . ')'), 'disponible' => false, 'motivo' => $e->getMessage()];
            }
        }
        return $resultado;
    }

    private function tieneReservasFuturas(int $idVehiculo): bool
    {
        $c = $this->pdo->prepare("SELECT COUNT(*) FROM reserva_vehiculo WHERE id_vehiculo = :v AND estado = 'activa' AND fin > NOW()");
        $c->execute([':v' => $idVehiculo]);
        return (int) $c->fetchColumn() > 0;
    }

    // ------------------------------------------------------------------
    // Agenda e historial
    // ------------------------------------------------------------------

    /** Reservas e indisponibilidades que tocan el día indicado. */
    public function agendaDia(string $fecha): array
    {
        $ini = $fecha . ' 00:00:00';
        $r = $this->pdo->prepare(
            "SELECT r.id_vehiculo, r.id_traslado, r.inicio, r.fin, et.codigo AS estado_traslado, tt.nombre AS tipo
               FROM reserva_vehiculo r
               INNER JOIN traslado t ON t.id_traslado = r.id_traslado
               INNER JOIN estado_traslado et ON et.id_estado = t.id_estado_actual
               INNER JOIN solicitud_traslado s ON s.id_solicitud = t.id_solicitud
               INNER JOIN tipo_traslado tt ON tt.id_tipo_traslado = s.id_tipo_traslado
              WHERE r.estado IN ('activa','cumplida') AND r.inicio < DATE_ADD(:i1, INTERVAL 1 DAY) AND r.fin > :i2
              ORDER BY r.inicio"
        );
        $r->execute([':i1' => $ini, ':i2' => $ini]);
        $i = $this->pdo->prepare(
            'SELECT id_indisponibilidad, id_vehiculo, inicio, fin, motivo, observacion FROM vehiculo_indisponibilidad
              WHERE activa = 1 AND inicio < DATE_ADD(:i1, INTERVAL 1 DAY) AND fin > :i2 ORDER BY inicio'
        );
        $i->execute([':i1' => $ini, ':i2' => $ini]);
        return ['reservas' => $r->fetchAll(), 'indisponibilidades' => $i->fetchAll()];
    }

    public function indisponibilidadesVigentes(int $idVehiculo): array
    {
        $c = $this->pdo->prepare(
            "SELECT i.*, CONCAT(u.nombre, ' ', u.apellido) AS registrado_por_nombre FROM vehiculo_indisponibilidad i
               INNER JOIN usuario u ON u.id_usuario = i.registrado_por
              WHERE i.id_vehiculo = :v AND i.activa = 1 AND i.fin > NOW() ORDER BY i.inicio"
        );
        $c->execute([':v' => $idVehiculo]);
        return $c->fetchAll();
    }

    public function historialDe(int $idVehiculo, int $limite = 50): array
    {
        $c = $this->pdo->prepare(
            "SELECT h.*, CONCAT(u.nombre, ' ', u.apellido) AS usuario FROM vehiculo_historial h
               INNER JOIN usuario u ON u.id_usuario = h.id_usuario
              WHERE h.id_vehiculo = :v ORDER BY h.id_historial_vehiculo DESC LIMIT " . max(1, min(500, $limite))
        );
        $c->execute([':v' => $idVehiculo]);
        return $c->fetchAll();
    }

    private function historial(int $idVehiculo, string $campo, ?string $anterior, ?string $nuevo, ?string $obs, int $idUsuario): void
    {
        $this->pdo->prepare(
            'INSERT INTO vehiculo_historial (id_vehiculo, campo, valor_anterior, valor_nuevo, observacion, id_usuario) VALUES (:v, :c, :a, :n, :o, :u)'
        )->execute([':v' => $idVehiculo, ':c' => $campo, ':a' => $anterior === null ? null : mb_substr($anterior, 0, 255), ':n' => $nuevo === null ? null : mb_substr($nuevo, 0, 255), ':o' => $obs, ':u' => $idUsuario]);
    }

    public function registrarHistorialUso(int $idVehiculo, string $texto, int $idUsuario): void
    {
        $this->historial($idVehiculo, 'uso', null, $texto, null, $idUsuario);
    }
}
