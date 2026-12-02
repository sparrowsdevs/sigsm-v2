<?php
/*
 * Solicitudes de traslado: ciclo de APROBACIÓN (Pendiente → Aprobada | Rechazada | Cancelada).
 * Al aprobar se crea el TRASLADO operativo en estado "Por asignar" (ver TrasladoModelo).
 *
 * Reglas implementadas en el servidor:
 *  - los campos exigidos dependen de las banderas del tipo de traslado (catálogo configurable);
 *  - nadie puede aprobar ni rechazar una solicitud propia;
 *  - el rechazo exige observación; la cancelación exige motivo;
 *  - la marca de fecha especial se copia al crear (no cambia si luego se edita el calendario);
 *  - el detalle confidencial vive en una tabla aparte y su lectura queda auditada.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Conexion BD/conexion.php';
require_once __DIR__ . '/../../Servicios Comunes/Seguridad/Http.php';
require_once __DIR__ . '/../../Servicios Comunes/Auditoria/Auditoria.php';
require_once __DIR__ . '/../../Servicios Comunes/Configuracion/Parametros.php';

class SolicitudModelo
{
    public const PENDIENTE = 'PENDIENTE';
    public const APROBADA = 'APROBADA';
    public const RECHAZADA = 'RECHAZADA';
    public const CANCELADA = 'CANCELADA';

    private PDO $pdo;
    /** Evento de seguridad a registrar DESPUÉS del rollback (si se registrara dentro, se revertiría). */
    private ?array $auditarTrasRevertir = null;

    public function __construct()
    {
        $this->pdo = Conexion::obtenerConexion();
    }

    // ------------------------------------------------------------------
    // Catálogos
    // ------------------------------------------------------------------

    public function tiposTraslado(bool $soloActivos = true): array
    {
        return $this->pdo->query('SELECT * FROM tipo_traslado' . ($soloActivos ? ' WHERE activo = 1' : '') . ' ORDER BY orden, nombre')->fetchAll();
    }

    public function prioridades(): array
    {
        return $this->pdo->query('SELECT id_prioridad, codigo, nombre, nivel, color FROM prioridad WHERE activo = 1 ORDER BY nivel')->fetchAll();
    }

    public function ubicacionesInstitucionales(): array
    {
        return $this->pdo->query(
            'SELECT id_ubicacion, nombre, calle, numero_puerta, esquina, localidad FROM ubicacion
              WHERE es_institucional = 1 AND activo = 1 ORDER BY nombre'
        )->fetchAll();
    }

    public function tiposElemento(): array
    {
        return $this->pdo->query('SELECT id_tipo_elemento, nombre FROM tipo_elemento ORDER BY id_tipo_elemento')->fetchAll();
    }

    public function estadosSolicitud(): array
    {
        return $this->pdo->query('SELECT codigo, nombre FROM estado_solicitud ORDER BY orden')->fetchAll();
    }

    /** Calendario activo (para resaltar fechas especiales en el formulario). */
    public function calendarioActivo(): array
    {
        return $this->pdo->query(
            "SELECT id_fecha_especial, nombre, DATE_FORMAT(fecha, '%Y-%m-%d') AS fecha, mes, dia, tipo, nivel_alerta, anticipacion_dias
               FROM calendario_especial WHERE activo = 1 ORDER BY COALESCE(mes, MONTH(fecha)), COALESCE(dia, DAY(fecha))"
        )->fetchAll();
    }

    /** Fecha especial que coincide con el día indicado (o false). */
    public function fechaEspecial(DateTimeInterface $fecha): array|false
    {
        $consulta = $this->pdo->prepare(
            "SELECT id_fecha_especial, nombre, nivel_alerta, anticipacion_dias FROM calendario_especial
              WHERE activo = 1 AND (fecha = :f OR (fecha IS NULL AND mes = :m AND dia = :d))
              ORDER BY nivel_alerta = 'importante' DESC, id_fecha_especial LIMIT 1"
        );
        $consulta->execute([':f' => $fecha->format('Y-m-d'), ':m' => (int) $fecha->format('n'), ':d' => (int) $fecha->format('j')]);
        return $consulta->fetch();
    }

    private function idPorCodigo(string $tabla, string $columnaId, string $codigo): int
    {
        $permitidas = ['estado_solicitud' => 'id_estado_solicitud', 'estado_traslado' => 'id_estado', 'tipo_traslado' => 'id_tipo_traslado', 'prioridad' => 'id_prioridad'];
        if (($permitidas[$tabla] ?? null) !== $columnaId) {
            throw new InvalidArgumentException('Catálogo no permitido.');
        }
        $consulta = $this->pdo->prepare("SELECT $columnaId FROM $tabla WHERE codigo = :c");
        $consulta->execute([':c' => $codigo]);
        $id = $consulta->fetchColumn();
        if ($id === false) {
            throw new RuntimeException("Falta el registro '$codigo' en $tabla (ejecute las migraciones).");
        }
        return (int) $id;
    }

    // ------------------------------------------------------------------
    // Alta
    // ------------------------------------------------------------------

    /**
     * Crea una solicitud en estado Pendiente. Valida según el tipo de traslado.
     * @param array $d datos ya normalizados por el controlador
     * @return array{id_solicitud:int, codigo:string, fecha_especial:?string, aviso:?string}
     */
    public function crear(array $d, int $idUsuario, ?int $idAreaUsuario): array
    {
        $tipo = $this->pdo->prepare('SELECT * FROM tipo_traslado WHERE id_tipo_traslado = :t AND activo = 1');
        $tipo->execute([':t' => $d['id_tipo_traslado']]);
        $tipo = $tipo->fetch();
        if ($tipo === false) {
            throw new ReglaDeNegocioException('Seleccione un tipo de traslado válido.');
        }

        // --- Paciente (solo si el tipo lo requiere)
        $ci = null;
        if ($tipo['requiere_paciente']) {
            if (!preg_match('/^\d{7,8}$/', $d['ci_paciente'] ?? '')) {
                throw new ReglaDeNegocioException('La cédula del paciente debe tener 7 u 8 dígitos (sin puntos ni guion).');
            }
            foreach (['nombre_paciente' => 'nombre', 'apellido_paciente' => 'apellido'] as $campo => $texto) {
                if (!preg_match("/^[\p{L}][\p{L}' .-]{1,99}$/u", $d[$campo] ?? '')) {
                    throw new ReglaDeNegocioException("Ingrese un $texto válido para el paciente.");
                }
            }
            $ci = $d['ci_paciente'];
        }

        // --- Equipamiento (camilla, silla, ninguno)
        $idElemento = null;
        if ($tipo['requiere_equipamiento']) {
            $idElemento = (int) ($d['id_tipo_elemento'] ?? 0);
            $existe = $this->pdo->prepare('SELECT COUNT(*) FROM tipo_elemento WHERE id_tipo_elemento = :e');
            $existe->execute([':e' => $idElemento]);
            if ((int) $existe->fetchColumn() === 0) {
                throw new ReglaDeNegocioException('Indique el equipamiento que necesita el paciente.');
            }
        }

        // --- Descripción de la carga
        $detalle = trim((string) ($d['detalle_carga'] ?? ''));
        if ($tipo['requiere_descripcion_carga'] && mb_strlen($detalle) < 3) {
            throw new ReglaDeNegocioException('Describa qué se traslada (por ejemplo: cantidad de cajas, tipo de material o personas).');
        }
        if (mb_strlen($detalle) > 500) {
            throw new ReglaDeNegocioException('La descripción de la carga no puede superar 500 caracteres.');
        }

        // --- Confidencialidad
        $confidencial = !empty($d['contiene_confidencial']);
        if ($confidencial && !$tipo['admite_confidencial']) {
            throw new ReglaDeNegocioException('Este tipo de traslado no admite documentación confidencial.');
        }
        if ($confidencial && mb_strlen(trim((string) ($d['conf_descripcion'] ?? ''))) < 3) {
            throw new ReglaDeNegocioException('Describa la documentación confidencial (solo la verán los usuarios autorizados).');
        }

        // --- Prioridad
        $prio = $this->pdo->prepare('SELECT COUNT(*) FROM prioridad WHERE id_prioridad = :p AND activo = 1');
        $prio->execute([':p' => $d['id_prioridad']]);
        if ((int) $prio->fetchColumn() === 0) {
            throw new ReglaDeNegocioException('Seleccione una prioridad válida.');
        }

        // --- Fecha y hora
        $fecha = $d['fecha_hora'];
        if (!$fecha instanceof DateTimeImmutable) {
            throw new ReglaDeNegocioException('Indique la fecha y hora solicitadas.');
        }
        if ($fecha->getTimestamp() < time() - 5 * 60) {
            throw new ReglaDeNegocioException('La fecha y hora solicitadas no pueden estar en el pasado.');
        }
        if ($fecha->getTimestamp() > strtotime('+1 year')) {
            throw new ReglaDeNegocioException('La fecha solicitada no puede superar un año de anticipación.');
        }

        $observaciones = trim((string) ($d['observaciones'] ?? ''));
        if (mb_strlen($observaciones) > 1000) {
            throw new ReglaDeNegocioException('Las observaciones no pueden superar 1000 caracteres.');
        }

        $this->pdo->beginTransaction();
        try {
            $idOrigen = $this->resolverUbicacion($d['origen'], 'origen', $idUsuario);
            $idDestino = $this->resolverUbicacion($d['destino'], 'destino', $idUsuario);
            if ($idOrigen === $idDestino) {
                throw new ReglaDeNegocioException('El origen y el destino no pueden ser el mismo lugar.');
            }

            if ($ci !== null) {
                $existe = $this->pdo->prepare('SELECT COUNT(*) FROM paciente WHERE ci = :ci');
                $existe->execute([':ci' => $ci]);
                if ((int) $existe->fetchColumn() === 0) {
                    $this->pdo->prepare('INSERT INTO paciente (ci, nombre, apellido) VALUES (:ci, :n, :a)')
                        ->execute([':ci' => $ci, ':n' => $d['nombre_paciente'], ':a' => $d['apellido_paciente']]);
                }
            }

            $especial = $this->fechaEspecial($fecha);
            $idCanal = (int) $this->pdo->query("SELECT id_canal FROM canal_solicitud WHERE nombre = 'App Interna'")->fetchColumn();
            if ($idCanal === 0) {
                throw new RuntimeException("Falta el canal 'App Interna' en canal_solicitud.");
            }

            $insertar = $this->pdo->prepare(
                'INSERT INTO solicitud_traslado
                    (ci_paciente, id_tipo_elemento, id_origen, id_destino, id_canal, id_usuario_solicita, estado_solicitud,
                     fecha_creacion, id_tipo_traslado, id_area_solicitante, id_prioridad, fecha_hora_solicitada, con_retorno,
                     detalle_carga, observaciones, contiene_confidencial, id_fecha_especial, nombre_fecha_especial, id_estado_solicitud)
                 VALUES (:ci, :elem, :o, :de, :canal, :u, NULL, NOW(), :tipo, :area, :prio, :fh, :ret, :det, :obs, :conf, :fe, :nfe, :est)'
            );
            $insertar->bindValue(':ci', $ci);
            $insertar->bindValue(':elem', $idElemento, $idElemento === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $insertar->bindValue(':o', $idOrigen, PDO::PARAM_INT);
            $insertar->bindValue(':de', $idDestino, PDO::PARAM_INT);
            $insertar->bindValue(':canal', $idCanal, PDO::PARAM_INT);
            $insertar->bindValue(':u', $idUsuario, PDO::PARAM_INT);
            $insertar->bindValue(':tipo', (int) $tipo['id_tipo_traslado'], PDO::PARAM_INT);
            $insertar->bindValue(':area', $idAreaUsuario, $idAreaUsuario === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $insertar->bindValue(':prio', (int) $d['id_prioridad'], PDO::PARAM_INT);
            $insertar->bindValue(':fh', $fecha->format('Y-m-d H:i:s'));
            $insertar->bindValue(':ret', !empty($d['con_retorno']) ? 1 : 0, PDO::PARAM_INT);
            $insertar->bindValue(':det', $detalle !== '' ? $detalle : null);
            $insertar->bindValue(':obs', $observaciones !== '' ? $observaciones : null);
            $insertar->bindValue(':conf', $confidencial ? 1 : 0, PDO::PARAM_INT);
            $insertar->bindValue(':fe', $especial ? (int) $especial['id_fecha_especial'] : null, $especial ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $insertar->bindValue(':nfe', $especial ? $especial['nombre'] : null);
            $insertar->bindValue(':est', $this->idPorCodigo('estado_solicitud', 'id_estado_solicitud', self::PENDIENTE), PDO::PARAM_INT);
            $insertar->execute();
            $idSolicitud = (int) $this->pdo->lastInsertId();

            if ($confidencial) {
                $bultos = (int) ($d['conf_bultos'] ?? 0);
                $this->pdo->prepare(
                    'INSERT INTO solicitud_confidencial (id_solicitud, descripcion_restringida, cantidad_bultos, identificador_precinto, destinatario_nombre, destinatario_cargo)
                     VALUES (:s, :d, :b, :p, :dn, :dc)'
                )->execute([
                    ':s' => $idSolicitud,
                    ':d' => mb_substr(trim((string) $d['conf_descripcion']), 0, 1000),
                    ':b' => $bultos > 0 ? $bultos : null,
                    ':p' => mb_substr(trim((string) ($d['conf_precinto'] ?? '')), 0, 80) ?: null,
                    ':dn' => mb_substr(trim((string) ($d['conf_destinatario'] ?? '')), 0, 150) ?: null,
                    ':dc' => mb_substr(trim((string) ($d['conf_cargo'] ?? '')), 0, 150) ?: null,
                ]);
            }

            $this->registrarHistorial($idSolicitud, null, null, self::PENDIENTE, null, $idUsuario, 'Solicitud creada');
            Auditoria::registrar('solicitud.crear', 'solicitud_traslado', $idSolicitud, null, [
                'tipo' => $tipo['codigo'], 'fecha_hora' => $fecha->format('Y-m-d H:i'), 'prioridad' => (int) $d['id_prioridad'],
                'confidencial' => $confidencial, 'fecha_especial' => $especial ? $especial['nombre'] : null,
            ]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            $this->registrarAuditoriaPendiente();
            throw $e;
        }

        $aviso = null;
        if ($especial && (int) $especial['anticipacion_dias'] > 0) {
            $dias = (int) floor(($fecha->getTimestamp() - time()) / 86400);
            if ($dias < (int) $especial['anticipacion_dias']) {
                $aviso = "La fecha corresponde a «{$especial['nombre']}». Se recomienda solicitar con {$especial['anticipacion_dias']} días de anticipación.";
            }
        }

        return [
            'id_solicitud' => $idSolicitud,
            'codigo' => self::codigo($idSolicitud),
            'fecha_especial' => $especial ? $especial['nombre'] : null,
            'aviso' => $aviso,
        ];
    }

    public static function codigo(int $idSolicitud): string
    {
        return sprintf('SOL-%05d', $idSolicitud);
    }

    /**
     * Origen/destino: ubicación institucional del catálogo o dirección estructurada.
     * Las direcciones particulares se guardan como ubicación NO institucional (no aparecen en el catálogo).
     */
    private function resolverUbicacion(array $u, string $rotulo, int $idUsuario): int
    {
        if (($u['modo'] ?? '') === 'institucional') {
            $consulta = $this->pdo->prepare('SELECT id_ubicacion FROM ubicacion WHERE id_ubicacion = :i AND es_institucional = 1 AND activo = 1');
            $consulta->execute([':i' => (int) ($u['id'] ?? 0)]);
            $id = $consulta->fetchColumn();
            if ($id === false) {
                throw new ReglaDeNegocioException("Seleccione un lugar de $rotulo válido.");
            }
            return (int) $id;
        }

        $calle = trim((string) ($u['calle'] ?? ''));
        $numero = trim((string) ($u['numero'] ?? ''));
        $esquina = trim((string) ($u['esquina'] ?? ''));
        $localidad = trim((string) ($u['localidad'] ?? ''));
        $referencia = trim((string) ($u['referencia'] ?? ''));
        if (mb_strlen($calle) < 3 || mb_strlen($calle) > 150) {
            throw new ReglaDeNegocioException("Indique la calle del $rotulo (3 a 150 caracteres).");
        }
        if (!preg_match('/^(\d{1,6}( ?(bis|[a-z]))?|s\/n)$/iu', $numero)) {
            throw new ReglaDeNegocioException("Número de puerta del $rotulo no válido (ej.: 1453, 1453 bis o S/N).");
        }
        if (mb_strlen($localidad) < 2 || mb_strlen($localidad) > 100) {
            throw new ReglaDeNegocioException("Indique la localidad del $rotulo.");
        }
        if (mb_strlen($esquina) > 150 || mb_strlen($referencia) > 255) {
            throw new ReglaDeNegocioException("La esquina o la referencia del $rotulo es demasiado larga.");
        }
        $nombre = mb_substr($calle . ' ' . $numero . ($esquina !== '' ? ' esq. ' . $esquina : '') . ', ' . $localidad, 0, 150);
        $this->pdo->prepare(
            'INSERT INTO ubicacion (nombre, es_institucional, calle, numero_puerta, esquina, localidad, referencia, activo, creado_por)
             VALUES (:n, 0, :c, :nu, :e, :l, :r, 1, :u)'
        )->execute([':n' => $nombre, ':c' => $calle, ':nu' => mb_strtoupper($numero), ':e' => $esquina ?: null, ':l' => $localidad, ':r' => $referencia ?: null, ':u' => $idUsuario]);
        return (int) $this->pdo->lastInsertId();
    }

    // ------------------------------------------------------------------
    // Consultas
    // ------------------------------------------------------------------

    private function sqlBase(): string
    {
        return "SELECT s.id_solicitud, s.fecha_creacion, s.fecha_hora_solicitada, s.con_retorno, s.detalle_carga, s.observaciones,
                       s.contiene_confidencial, s.nombre_fecha_especial, s.origen_legacy, s.id_usuario_solicita, s.id_area_solicitante,
                       s.fecha_resolucion, s.observacion_resolucion, s.ci_paciente, s.id_tipo_elemento,
                       es.codigo AS estado_codigo, es.nombre AS estado_nombre,
                       tt.codigo AS tipo_codigo, tt.nombre AS tipo_nombre,
                       pr.codigo AS prioridad_codigo, pr.nombre AS prioridad_nombre, pr.color AS prioridad_color, pr.nivel AS prioridad_nivel,
                       a.nombre AS area_nombre,
                       CONCAT(us.nombre, ' ', us.apellido) AS solicitante,
                       CONCAT(ur.nombre, ' ', ur.apellido) AS resuelto_por,
                       p.nombre AS paciente_nombre, p.apellido AS paciente_apellido,
                       te.nombre AS elemento,
                       uo.nombre AS origen, uo.es_institucional AS origen_inst, ud.nombre AS destino, ud.es_institucional AS destino_inst,
                       t.id_traslado, et.codigo AS traslado_codigo, et.nombre AS traslado_estado,
                       t.hora_prevista, t.hora_fin_estimada, t.hora_real, t.hora_retorno, t.id_vehiculo, t.id_chofer, t.id_enfermero,
                       v.matricula, v.identificador_interno,
                       CONCAT(uc.nombre, ' ', uc.apellido) AS chofer, CONCAT(ua.nombre, ' ', ua.apellido) AS acompanante
                  FROM solicitud_traslado s
                  INNER JOIN estado_solicitud es ON es.id_estado_solicitud = s.id_estado_solicitud
                  INNER JOIN tipo_traslado tt ON tt.id_tipo_traslado = s.id_tipo_traslado
                  INNER JOIN prioridad pr ON pr.id_prioridad = s.id_prioridad
                  INNER JOIN usuario us ON us.id_usuario = s.id_usuario_solicita
                  INNER JOIN ubicacion uo ON uo.id_ubicacion = s.id_origen
                  INNER JOIN ubicacion ud ON ud.id_ubicacion = s.id_destino
                  LEFT JOIN area a ON a.id_area = s.id_area_solicitante
                  LEFT JOIN usuario ur ON ur.id_usuario = s.id_usuario_resuelve
                  LEFT JOIN paciente p ON p.ci = s.ci_paciente
                  LEFT JOIN tipo_elemento te ON te.id_tipo_elemento = s.id_tipo_elemento
                  LEFT JOIN traslado t ON t.id_solicitud = s.id_solicitud
                  LEFT JOIN estado_traslado et ON et.id_estado = t.id_estado_actual
                  LEFT JOIN vehiculo v ON v.id_vehiculo = t.id_vehiculo
                  LEFT JOIN usuario uc ON uc.id_usuario = t.id_chofer
                  LEFT JOIN usuario ua ON ua.id_usuario = t.id_enfermero";
    }

    /**
     * Listado con filtros. $condicion/$parametros: restricción de alcance ya armada.
     * Filtros: estado (codigo), tipo (codigo), desde/hasta (Y-m-d sobre fecha solicitada), texto, solo_especiales, excluir_propias.
     */
    /** Arma el WHERE común de listado y conteo (mismos filtros en ambos). */
    private function condiciones(string $condicion, array &$parametros, array $f): string
    {
        $where = [$condicion];
        if (!empty($f['estado'])) {
            $where[] = 'es.codigo = :f_estado';
            $parametros[':f_estado'] = $f['estado'];
        }
        if (!empty($f['tipo'])) {
            $where[] = 'tt.codigo = :f_tipo';
            $parametros[':f_tipo'] = $f['tipo'];
        }
        if (!empty($f['desde'])) {
            $where[] = 's.fecha_hora_solicitada >= :f_desde';
            $parametros[':f_desde'] = $f['desde'] . ' 00:00:00';
        }
        if (!empty($f['hasta'])) {
            $where[] = 's.fecha_hora_solicitada < DATE_ADD(:f_hasta, INTERVAL 1 DAY)';
            $parametros[':f_hasta'] = $f['hasta'];
        }
        if (!empty($f['solo_especiales'])) {
            $where[] = 's.nombre_fecha_especial IS NOT NULL';
        }
        if (!empty($f['excluir_usuario'])) {
            $where[] = 's.id_usuario_solicita <> :f_excl';
            $parametros[':f_excl'] = (int) $f['excluir_usuario'];
        }
        if (!empty($f['texto'])) {
            $where[] = "(CONCAT('SOL-', LPAD(s.id_solicitud, 5, '0')) LIKE :f_t1 OR uo.nombre LIKE :f_t2 OR ud.nombre LIKE :f_t3 OR CONCAT(us.nombre, ' ', us.apellido) LIKE :f_t4 OR tt.nombre LIKE :f_t5)";
            foreach ([':f_t1', ':f_t2', ':f_t3', ':f_t4', ':f_t5'] as $m) {
                $parametros[$m] = '%' . $f['texto'] . '%';
            }
        }
        return implode(' AND ', $where);
    }

    /**
     * Listado con filtros y paginación EN SQL (LIMIT/OFFSET).
     * $condicion/$parametros: restricción de alcance ya armada.
     * Filtros: estado (codigo), tipo (codigo), desde/hasta (Y-m-d sobre fecha solicitada), texto, solo_especiales, excluir_usuario.
     */
    public function listar(string $condicion, array $parametros, array $f = [], int $limite = 200, int $offset = 0): array
    {
        $where = $this->condiciones($condicion, $parametros, $f);
        $orden = $f['orden'] ?? 's.fecha_creacion DESC';
        $orden = in_array($orden, ['s.fecha_creacion DESC', 'bandeja'], true) ? $orden : 's.fecha_creacion DESC';
        if ($orden === 'bandeja') {
            $orden = 'pr.nivel DESC, (s.nombre_fecha_especial IS NOT NULL) DESC, s.fecha_hora_solicitada ASC, s.id_solicitud ASC';
        } else {
            $orden .= ', s.id_solicitud DESC';
        }
        $sql = $this->sqlBase() . " WHERE $where ORDER BY $orden LIMIT :lim OFFSET :off";
        $consulta = $this->pdo->prepare($sql);
        foreach ($parametros as $k => $v) {
            $consulta->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $consulta->bindValue(':lim', max(1, min(20000, $limite)), PDO::PARAM_INT);
        $consulta->bindValue(':off', max(0, $offset), PDO::PARAM_INT);
        $consulta->execute();
        return $consulta->fetchAll();
    }

    /** Total de filas del listado con los mismos filtros (para la paginación). */
    public function contarListado(string $condicion, array $parametros, array $f = []): int
    {
        $where = $this->condiciones($condicion, $parametros, $f);
        $consulta = $this->pdo->prepare(
            "SELECT COUNT(*) FROM solicitud_traslado s
               INNER JOIN estado_solicitud es ON es.id_estado_solicitud = s.id_estado_solicitud
               INNER JOIN tipo_traslado tt ON tt.id_tipo_traslado = s.id_tipo_traslado
               INNER JOIN usuario us ON us.id_usuario = s.id_usuario_solicita
               INNER JOIN ubicacion uo ON uo.id_ubicacion = s.id_origen
               INNER JOIN ubicacion ud ON ud.id_ubicacion = s.id_destino
              WHERE $where"
        );
        $consulta->execute($parametros);
        return (int) $consulta->fetchColumn();
    }

    public function contar(string $condicion, array $parametros, ?string $estado = null): int
    {
        $sql = 'SELECT COUNT(*) FROM solicitud_traslado s INNER JOIN estado_solicitud es ON es.id_estado_solicitud = s.id_estado_solicitud WHERE ' . $condicion;
        if ($estado !== null) {
            $sql .= ' AND es.codigo = :c_estado';
            $parametros[':c_estado'] = $estado;
        }
        $consulta = $this->pdo->prepare($sql);
        $consulta->execute($parametros);
        return (int) $consulta->fetchColumn();
    }

    public function buscar(int $idSolicitud, bool $bloquear = false): array|false
    {
        if ($bloquear) {
            // Se bloquea SOLO la fila de la solicitud (no las tablas unidas en la consulta de detalle)
            $this->pdo->prepare('SELECT id_solicitud FROM solicitud_traslado WHERE id_solicitud = :id FOR UPDATE')->execute([':id' => $idSolicitud]);
        }
        $consulta = $this->pdo->prepare($this->sqlBase() . ' WHERE s.id_solicitud = :id');
        $consulta->execute([':id' => $idSolicitud]);
        return $consulta->fetch();
    }

    /** Detalle de una dirección (para mostrar la dirección particular solo en el detalle). */
    public function ubicacionCompleta(int $idUbicacion): array|false
    {
        $c = $this->pdo->prepare('SELECT * FROM ubicacion WHERE id_ubicacion = :i');
        $c->execute([':i' => $idUbicacion]);
        return $c->fetch();
    }

    public function idsUbicaciones(int $idSolicitud): array
    {
        $c = $this->pdo->prepare('SELECT id_origen, id_destino FROM solicitud_traslado WHERE id_solicitud = :s');
        $c->execute([':s' => $idSolicitud]);
        return $c->fetch() ?: [];
    }

    /** Detalle confidencial: SOLO para quien tiene permiso. La lectura queda auditada. */
    public function detalleConfidencial(int $idSolicitud): array|false
    {
        $c = $this->pdo->prepare('SELECT * FROM solicitud_confidencial WHERE id_solicitud = :s');
        $c->execute([':s' => $idSolicitud]);
        $fila = $c->fetch();
        if ($fila !== false) {
            Auditoria::registrar('confidencial.ver', 'solicitud_confidencial', $idSolicitud, null, null, 'Consulta del detalle confidencial');
        }
        return $fila;
    }

    public function historial(int $idSolicitud): array
    {
        $c = $this->pdo->prepare(
            "SELECT h.fecha_hora, h.estado_anterior, h.observacion, h.id_traslado,
                    es.codigo AS sol_codigo, es.nombre AS sol_nombre, et.codigo AS tr_codigo, et.nombre AS tr_nombre,
                    CONCAT(u.nombre, ' ', u.apellido) AS usuario
               FROM historial_estado h
               INNER JOIN usuario u ON u.id_usuario = h.id_usuario
               LEFT JOIN estado_solicitud es ON es.id_estado_solicitud = h.id_estado_solicitud
               LEFT JOIN estado_traslado et ON et.id_estado = h.id_estado
              WHERE h.id_solicitud = :s ORDER BY h.id_historial"
        );
        $c->execute([':s' => $idSolicitud]);
        return $c->fetchAll();
    }

    public function entregas(int $idSolicitud): array
    {
        $c = $this->pdo->prepare(
            "SELECT e.*, CONCAT(u.nombre, ' ', u.apellido) AS entregado_por_nombre
               FROM entrega e INNER JOIN usuario u ON u.id_usuario = e.entregado_por
              WHERE e.id_solicitud = :s ORDER BY e.id_entrega"
        );
        $c->execute([':s' => $idSolicitud]);
        return $c->fetchAll();
    }

    // ------------------------------------------------------------------
    // Resolución
    // ------------------------------------------------------------------

    /** Aprueba: crea el traslado operativo en "Por asignar". */
    public function aprobar(int $idSolicitud, int $idUsuario, ?string $observacion): int
    {
        $observacion = $this->normalizarTexto($observacion, 1000);
        $this->pdo->beginTransaction();
        try {
            $s = $this->bloquearPendiente($idSolicitud, $idUsuario, 'aprobar');
            // 2.0.6: no se aprueba con datos inválidos (misma regla que el alta: la fecha no puede haber pasado)
            if (strtotime((string) $s['fecha_hora_solicitada']) < time() - 5 * 60) {
                throw new ReglaDeNegocioException('La fecha solicitada ya pasó. Corríjala desde «Ver detalle» o rechace la solicitud.');
            }

            $this->pdo->prepare(
                'UPDATE solicitud_traslado SET id_estado_solicitud = :e, id_usuario_resuelve = :u, fecha_resolucion = NOW(), observacion_resolucion = :o
                  WHERE id_solicitud = :s'
            )->execute([':e' => $this->idPorCodigo('estado_solicitud', 'id_estado_solicitud', self::APROBADA), ':u' => $idUsuario, ':o' => $observacion, ':s' => $idSolicitud]);

            $ids = $this->idsUbicaciones($idSolicitud);
            $idRuta = $this->obtenerOCrearRuta((int) $ids['id_origen'], (int) $ids['id_destino']);
            $duracion = max(15, Parametros::entero('traslados.duracion_estimada_min'));
            $idEstadoTr = $this->idPorCodigo('estado_traslado', 'id_estado', 'POR_ASIGNAR');
            $this->pdo->prepare(
                'INSERT INTO traslado (id_solicitud, id_ruta, hora_prevista, hora_fin_estimada, id_estado_actual)
                 VALUES (:s, :r, :h, DATE_ADD(:h2, INTERVAL :d MINUTE), :e)'
            )->execute([':s' => $idSolicitud, ':r' => $idRuta, ':h' => $s['fecha_hora_solicitada'], ':h2' => $s['fecha_hora_solicitada'], ':d' => $duracion, ':e' => $idEstadoTr]);
            $idTraslado = (int) $this->pdo->lastInsertId();

            $this->registrarHistorial($idSolicitud, null, self::PENDIENTE, self::APROBADA, null, $idUsuario, $observacion ?? 'Solicitud aprobada');
            $this->registrarHistorial($idSolicitud, $idTraslado, null, null, 'POR_ASIGNAR', $idUsuario, 'Traslado generado: pendiente de asignación de unidad y personal');
            Auditoria::registrar('solicitud.aprobar', 'solicitud_traslado', $idSolicitud, ['estado' => self::PENDIENTE], ['estado' => self::APROBADA, 'id_traslado' => $idTraslado], $observacion);
            $this->pdo->commit();
            return $idTraslado;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            $this->registrarAuditoriaPendiente();
            throw $e;
        }
    }

    public function rechazar(int $idSolicitud, int $idUsuario, ?string $observacion): void
    {
        $observacion = $this->normalizarTexto($observacion, 1000);
        if ($observacion === null || mb_strlen($observacion) < 5) {
            throw new ReglaDeNegocioException('Para rechazar debe indicar el motivo (al menos 5 caracteres).');
        }
        $this->pdo->beginTransaction();
        try {
            $this->bloquearPendiente($idSolicitud, $idUsuario, 'rechazar');
            $this->pdo->prepare(
                'UPDATE solicitud_traslado SET id_estado_solicitud = :e, id_usuario_resuelve = :u, fecha_resolucion = NOW(), observacion_resolucion = :o
                  WHERE id_solicitud = :s'
            )->execute([':e' => $this->idPorCodigo('estado_solicitud', 'id_estado_solicitud', self::RECHAZADA), ':u' => $idUsuario, ':o' => $observacion, ':s' => $idSolicitud]);
            $this->registrarHistorial($idSolicitud, null, self::PENDIENTE, self::RECHAZADA, null, $idUsuario, $observacion);
            Auditoria::registrar('solicitud.rechazar', 'solicitud_traslado', $idSolicitud, ['estado' => self::PENDIENTE], ['estado' => self::RECHAZADA], $observacion);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            $this->registrarAuditoriaPendiente();
            throw $e;
        }
    }

    /** Cancela una solicitud PENDIENTE (las aprobadas se cancelan desde el traslado). */
    public function cancelar(int $idSolicitud, int $idUsuario, ?string $motivo): void
    {
        $motivo = $this->normalizarTexto($motivo, 1000);
        if ($motivo === null || mb_strlen($motivo) < 3) {
            throw new ReglaDeNegocioException('Indique el motivo de la cancelación.');
        }
        $this->pdo->beginTransaction();
        try {
            $s = $this->buscar($idSolicitud, true);
            if ($s === false) {
                throw new ReglaDeNegocioException('La solicitud no existe.');
            }
            if ($s['estado_codigo'] !== self::PENDIENTE) {
                throw new ReglaDeNegocioException('Solo se pueden cancelar solicitudes pendientes. Si ya fue aprobada, la cancelación se hace sobre el traslado.');
            }
            $this->pdo->prepare('UPDATE solicitud_traslado SET id_estado_solicitud = :e, fecha_resolucion = NOW(), id_usuario_resuelve = :u, observacion_resolucion = :o WHERE id_solicitud = :s')
                ->execute([':e' => $this->idPorCodigo('estado_solicitud', 'id_estado_solicitud', self::CANCELADA), ':u' => $idUsuario, ':o' => $motivo, ':s' => $idSolicitud]);
            $this->registrarHistorial($idSolicitud, null, self::PENDIENTE, self::CANCELADA, null, $idUsuario, $motivo);
            Auditoria::registrar('solicitud.cancelar', 'solicitud_traslado', $idSolicitud, ['estado' => self::PENDIENTE], ['estado' => self::CANCELADA], $motivo);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            $this->registrarAuditoriaPendiente();
            throw $e;
        }
    }

    /** 2.0.6: valores actuales de los campos modificables y banderas del tipo (para el formulario de edición). */
    public function datosEditables(int $idSolicitud): array|false
    {
        $c = $this->pdo->prepare(
            'SELECT s.id_prioridad, s.fecha_hora_solicitada, s.con_retorno, s.detalle_carga, s.observaciones, s.id_tipo_elemento, s.id_origen, s.id_destino,
                    t.requiere_equipamiento, t.requiere_descripcion_carga, t.requiere_paciente
               FROM solicitud_traslado s INNER JOIN tipo_traslado t ON t.id_tipo_traslado = s.id_tipo_traslado WHERE s.id_solicitud = :s'
        );
        $c->execute([':s' => $idSolicitud]);
        return $c->fetch();
    }

    /**
     * 2.0.6 — Modificación de una solicitud PENDIENTE por quien puede resolverla (antes de aprobarla).
     *
     * Campos modificables (operativos): prioridad, fecha y hora solicitadas, retorno, origen, destino,
     * equipamiento (si el tipo lo requiere), descripción de la carga y observaciones.
     * Campos protegidos (identificación, autoría y trazabilidad): código, tipo de traslado, paciente
     * (CI, nombre, apellido), solicitante, área, fecha de creación, canal, estado y la marca/detalle
     * de documentación confidencial (cambiar eso cambia quién puede verla).
     * Mismas reglas que el alta; misma verificación que aprobar (pendiente y no propia, con bloqueo de fila).
     * No cambia el estado ni genera traslados. Queda en el historial y en la auditoría (antes / después).
     *
     * @return array{cambios: list<string>}
     */
    public function modificarPendiente(int $idSolicitud, array $d, int $idUsuario): array
    {
        $motivo = $this->normalizarTexto($d['motivo'] ?? null, 500);
        if ($motivo === null || mb_strlen($motivo) < 5) {
            throw new ReglaDeNegocioException('Indique el motivo de la modificación (al menos 5 caracteres).');
        }
        $this->pdo->beginTransaction();
        try {
            $this->bloquearPendiente($idSolicitud, $idUsuario, 'modificar');
            $act = $this->pdo->prepare(
                'SELECT s.id_prioridad, s.fecha_hora_solicitada, s.con_retorno, s.detalle_carga, s.observaciones, s.id_tipo_elemento,
                        s.id_origen, s.id_destino, t.requiere_equipamiento, t.requiere_descripcion_carga
                   FROM solicitud_traslado s INNER JOIN tipo_traslado t ON t.id_tipo_traslado = s.id_tipo_traslado
                  WHERE s.id_solicitud = :s'
            );
            $act->execute([':s' => $idSolicitud]);
            $a = $act->fetch();

            $prio = $this->pdo->prepare('SELECT nombre FROM prioridad WHERE id_prioridad = :p AND activo = 1');
            $prio->execute([':p' => (int) ($d['id_prioridad'] ?? 0)]);
            if ($prio->fetchColumn() === false) {
                throw new ReglaDeNegocioException('Seleccione una prioridad válida.');
            }
            $fecha = $d['fecha_hora'] ?? null;
            if (!$fecha instanceof DateTimeImmutable) {
                throw new ReglaDeNegocioException('Indique la fecha y hora solicitadas (dd/mm/aaaa hh:mm).');
            }
            $fechaCambia = $fecha->format('Y-m-d H:i') !== substr((string) $a['fecha_hora_solicitada'], 0, 16);
            if ($fechaCambia && $fecha->getTimestamp() < time() - 5 * 60) {
                throw new ReglaDeNegocioException('La fecha y hora solicitadas no pueden estar en el pasado.');
            }
            if ($fecha->getTimestamp() > strtotime('+1 year')) {
                throw new ReglaDeNegocioException('La fecha solicitada no puede superar un año de anticipación.');
            }
            $idElemento = $a['id_tipo_elemento'] === null ? null : (int) $a['id_tipo_elemento'];
            if ($a['requiere_equipamiento']) {
                $idElemento = (int) ($d['id_tipo_elemento'] ?? 0);
                $e = $this->pdo->prepare('SELECT COUNT(*) FROM tipo_elemento WHERE id_tipo_elemento = :e');
                $e->execute([':e' => $idElemento]);
                if ((int) $e->fetchColumn() === 0) {
                    throw new ReglaDeNegocioException('Indique el equipamiento que necesita el paciente.');
                }
            }
            $detalle = trim((string) ($d['detalle_carga'] ?? ''));
            if ($a['requiere_descripcion_carga'] && mb_strlen($detalle) < 3) {
                throw new ReglaDeNegocioException('Describa qué se traslada.');
            }
            if (mb_strlen($detalle) > 500) {
                throw new ReglaDeNegocioException('La descripción de la carga no puede superar 500 caracteres.');
            }
            $obs = trim((string) ($d['observaciones'] ?? ''));
            if (mb_strlen($obs) > 1000) {
                throw new ReglaDeNegocioException('Las observaciones no pueden superar 1000 caracteres.');
            }
            // Origen y destino: si no cambian, se conserva la misma ubicación (no se crean filas nuevas)
            $ubic = function (array $u, int $actual, string $rotulo) use ($idUsuario): int {
                if (($u['modo'] ?? '') === 'actual') {
                    return $actual;
                }
                if (($u['modo'] ?? '') === 'institucional' && (int) ($u['id'] ?? 0) === $actual) {
                    return $actual;
                }
                return $this->resolverUbicacion($u, $rotulo, $idUsuario);
            };
            $idOrigen = $ubic($d['origen'] ?? ['modo' => 'actual'], (int) $a['id_origen'], 'origen');
            $idDestino = $ubic($d['destino'] ?? ['modo' => 'actual'], (int) $a['id_destino'], 'destino');
            if ($idOrigen === $idDestino) {
                throw new ReglaDeNegocioException('El origen y el destino no pueden ser el mismo lugar.');
            }

            $nombreUbic = function (int $id): string { $u = $this->ubicacionCompleta($id); return $u ? ($u['es_institucional'] ? $u['nombre'] : 'Dirección particular: ' . $u['nombre']) : (string) $id; };
            $nombrePrio = function (int $id): string { $c = $this->pdo->prepare('SELECT nombre FROM prioridad WHERE id_prioridad = :p'); $c->execute([':p' => $id]); return (string) $c->fetchColumn(); };
            $nuevo = [
                'prioridad' => [(int) $a['id_prioridad'], (int) $d['id_prioridad'], $nombrePrio],
                'fecha_hora' => [substr((string) $a['fecha_hora_solicitada'], 0, 16), $fecha->format('Y-m-d H:i'), null],
                'con_retorno' => [(bool) $a['con_retorno'], !empty($d['con_retorno']), null],
                'origen' => [(int) $a['id_origen'], $idOrigen, $nombreUbic],
                'destino' => [(int) $a['id_destino'], $idDestino, $nombreUbic],
                'equipamiento' => [$a['id_tipo_elemento'] === null ? null : (int) $a['id_tipo_elemento'], $idElemento, null],
                'detalle_carga' => [(string) ($a['detalle_carga'] ?? ''), $detalle, null],
                'observaciones' => [(string) ($a['observaciones'] ?? ''), $obs, null],
            ];
            $antes = $despues = [];
            foreach ($nuevo as $campo => [$viejo, $valor, $leer]) {
                if ($viejo !== $valor) {
                    $antes[$campo] = $leer ? $leer($viejo) : $viejo;
                    $despues[$campo] = $leer ? $leer($valor) : $valor;
                }
            }
            if ($despues === []) {
                throw new ReglaDeNegocioException('No hay cambios para guardar.');
            }
            $especial = $this->fechaEspecial($fecha);
            $this->pdo->prepare(
                'UPDATE solicitud_traslado SET id_prioridad = :p, fecha_hora_solicitada = :f, con_retorno = :r, id_origen = :o, id_destino = :de,
                        id_tipo_elemento = :el, detalle_carga = :dc, observaciones = :ob, id_fecha_especial = :fe, nombre_fecha_especial = :nfe
                  WHERE id_solicitud = :s'
            )->execute([
                ':p' => (int) $d['id_prioridad'], ':f' => $fecha->format('Y-m-d H:i:s'), ':r' => !empty($d['con_retorno']) ? 1 : 0,
                ':o' => $idOrigen, ':de' => $idDestino, ':el' => $idElemento, ':dc' => $detalle !== '' ? $detalle : null,
                ':ob' => $obs !== '' ? $obs : null, ':fe' => $especial ? (int) $especial['id_fecha_especial'] : null,
                ':nfe' => $especial ? $especial['nombre'] : null, ':s' => $idSolicitud,
            ]);
            $rotulos = ['prioridad' => 'prioridad', 'fecha_hora' => 'fecha y hora', 'con_retorno' => 'retorno', 'origen' => 'origen', 'destino' => 'destino',
                        'equipamiento' => 'equipamiento', 'detalle_carga' => 'carga', 'observaciones' => 'observaciones'];
            $lista = implode(', ', array_map(static fn ($c) => $rotulos[$c], array_keys($despues)));
            $this->registrarHistorial($idSolicitud, null, self::PENDIENTE, self::PENDIENTE, null, $idUsuario, "Datos modificados ($lista). Motivo: $motivo");
            Auditoria::registrar('solicitud.modificar', 'solicitud_traslado', $idSolicitud, $antes, $despues, $motivo);
            $this->pdo->commit();
            return ['cambios' => array_keys($despues), 'descripcion' => $lista];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            $this->registrarAuditoriaPendiente();
            throw $e;
        }
    }

    /** Bloquea la fila y verifica: existe, está pendiente y NO es propia. */
    private function bloquearPendiente(int $idSolicitud, int $idUsuario, string $accion): array
    {
        $s = $this->buscar($idSolicitud, true);
        if ($s === false) {
            throw new ReglaDeNegocioException('La solicitud no existe.');
        }
        if ((int) $s['id_usuario_solicita'] === $idUsuario) {
            $this->auditarTrasRevertir = ["solicitud.$accion", 'solicitud_traslado', $idSolicitud, 'Intento de resolver una solicitud propia'];
            throw new ReglaDeNegocioException('No puede ' . $accion . ' una solicitud creada por usted. Debe resolverla otro responsable.');
        }
        if ($s['estado_codigo'] !== self::PENDIENTE) {
            throw new ReglaDeNegocioException('La solicitud ya fue resuelta (' . $s['estado_nombre'] . ').');
        }
        return $s;
    }

    // ------------------------------------------------------------------
    // Auxiliares
    // ------------------------------------------------------------------

    private function registrarAuditoriaPendiente(): void
    {
        if ($this->auditarTrasRevertir !== null) {
            [$accion, $entidad, $id, $motivo] = $this->auditarTrasRevertir;
            $this->auditarTrasRevertir = null;
            Auditoria::registrarSeguro($accion, $entidad, $id, $motivo);
        }
    }

    /**
     * Registra un cambio en el historial. Para la etapa de solicitud se indica el
     * código de estado de solicitud; para la etapa operativa, el código de estado de traslado.
     */
    public function registrarHistorial(int $idSolicitud, ?int $idTraslado, ?string $anterior, ?string $nuevoSol, ?string $nuevoTr, int $idUsuario, ?string $observacion): void
    {
        $this->pdo->prepare(
            'INSERT INTO historial_estado (id_solicitud, id_traslado, id_estado, id_estado_solicitud, estado_anterior, id_usuario, observacion)
             VALUES (:s, :t, :et, :es, :ant, :u, :o)'
        )->execute([
            ':s' => $idSolicitud,
            ':t' => $idTraslado,
            ':et' => $nuevoTr === null ? null : $this->idPorCodigo('estado_traslado', 'id_estado', $nuevoTr),
            ':es' => $nuevoSol === null ? null : $this->idPorCodigo('estado_solicitud', 'id_estado_solicitud', $nuevoSol),
            ':ant' => $anterior,
            ':u' => $idUsuario,
            ':o' => $observacion === null ? null : mb_substr($observacion, 0, 1000),
        ]);
    }

    private function obtenerOCrearRuta(int $idOrigen, int $idDestino): int
    {
        $b = $this->pdo->prepare('SELECT id_ruta FROM ruta WHERE id_origen = :o AND id_destino = :d LIMIT 1');
        $b->execute([':o' => $idOrigen, ':d' => $idDestino]);
        $id = $b->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $this->pdo->prepare('INSERT INTO ruta (id_origen, id_destino) VALUES (:o, :d)')->execute([':o' => $idOrigen, ':d' => $idDestino]);
        return (int) $this->pdo->lastInsertId();
    }

    private function normalizarTexto(?string $texto, int $max): ?string
    {
        $texto = trim(preg_replace('/[^\P{C}\n]+/u', '', (string) $texto) ?? '');
        if ($texto === '') {
            return null;
        }
        if (mb_strlen($texto) > $max) {
            throw new ReglaDeNegocioException("El texto no puede superar $max caracteres.");
        }
        return $texto;
    }
}
