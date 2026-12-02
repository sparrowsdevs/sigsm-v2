<?php
/*
 * Usuarios, credenciales y asignaciones de rol.
 * Las asignaciones nunca se borran: se revocan (fecha_revocacion) o vencen (vigente_hasta).
 */
declare(strict_types=1);

require_once __DIR__ . '/../Conexion BD/conexion.php';
require_once __DIR__ . '/../Permisos/Autorizacion.php';

class UsuarioModelo
{
    private PDO $conexion;

    public function __construct()
    {
        $this->conexion = Conexion::obtenerConexion();
    }

    // ------------------------------------------------------------------
    // Autenticación y sesión
    // ------------------------------------------------------------------

    public function buscarParaLogin(string $cedula): array|false
    {
        $consulta = $this->conexion->prepare(
            'SELECT id_usuario, cedula, contrasena, nombre, apellido, activo, id_area, version_permisos,
                    intentos_fallidos, bloqueado_hasta, debe_cambiar_contrasena
               FROM usuario WHERE cedula = :cedula'
        );
        $consulta->execute([':cedula' => $cedula]);
        return $consulta->fetch();
    }

    /** Suma un intento fallido; al llegar al máximo bloquea temporalmente. Devuelve true si quedó bloqueado. */
    public function registrarIntentoFallido(int $idUsuario, int $maximo, int $minutosBloqueo): bool
    {
        $maximo = max(1, $maximo);
        $this->conexion->beginTransaction();
        try {
            $leer = $this->conexion->prepare('SELECT intentos_fallidos FROM usuario WHERE id_usuario = :u FOR UPDATE');
            $leer->execute([':u' => $idUsuario]);
            $intentos = (int) $leer->fetchColumn() + 1;
            $bloquear = $intentos >= $maximo;
            $act = $this->conexion->prepare(
                'UPDATE usuario SET intentos_fallidos = :i,
                        bloqueado_hasta = IF(:b = 1, DATE_ADD(NOW(), INTERVAL :min MINUTE), bloqueado_hasta)
                  WHERE id_usuario = :u'
            );
            $act->execute([':i' => $bloquear ? 0 : $intentos, ':b' => $bloquear ? 1 : 0, ':min' => max(1, $minutosBloqueo), ':u' => $idUsuario]);
            $this->conexion->commit();
            return $bloquear;
        } catch (Throwable $e) {
            $this->conexion->rollBack();
            throw $e;
        }
    }

    public function registrarAccesoExitoso(int $idUsuario): void
    {
        $this->conexion->prepare('UPDATE usuario SET intentos_fallidos = 0, bloqueado_hasta = NULL, ultimo_acceso = NOW() WHERE id_usuario = :u')
            ->execute([':u' => $idUsuario]);
    }

    public function actualizarHash(int $idUsuario, string $hash): void
    {
        $this->conexion->prepare('UPDATE usuario SET contrasena = :h WHERE id_usuario = :u')->execute([':h' => $hash, ':u' => $idUsuario]);
    }

    /** Datos mínimos para revalidar la sesión en cada request (consulta por clave primaria). */
    public function estadoSesion(int $idUsuario): array|false
    {
        $consulta = $this->conexion->prepare('SELECT activo, version_permisos, id_area FROM usuario WHERE id_usuario = :u');
        $consulta->execute([':u' => $idUsuario]);
        return $consulta->fetch();
    }

    // ------------------------------------------------------------------
    // Consulta de usuarios
    // ------------------------------------------------------------------

    public function buscarPorId(int $idUsuario): array|false
    {
        $consulta = $this->conexion->prepare(
            'SELECT u.id_usuario, u.cedula, u.nombre, u.apellido, u.email, u.activo, u.id_area, a.nombre AS area,
                    u.ultimo_acceso, u.fecha_alta, u.motivo_estado, u.bloqueado_hasta, u.debe_cambiar_contrasena
               FROM usuario u LEFT JOIN area a ON a.id_area = u.id_area
              WHERE u.id_usuario = :u'
        );
        $consulta->execute([':u' => $idUsuario]);
        return $consulta->fetch();
    }

    /**
     * Listado paginado con búsqueda y filtro de alcance (condición SQL ya armada por Autorizacion).
     * @return array{filas: array, total: int}
     */
    public function listar(string $condicionAlcance, array $parametros, string $busqueda, ?int $idArea, ?string $estado, int $pagina, int $porPagina = 25): array
    {
        $where = [$condicionAlcance];
        if ($busqueda !== '') {
            $where[] = '(u.cedula LIKE :b1 OR u.nombre LIKE :b2 OR u.apellido LIKE :b3 OR u.email LIKE :b4)';
            foreach ([':b1', ':b2', ':b3', ':b4'] as $m) {
                $parametros[$m] = '%' . $busqueda . '%';
            }
        }
        if ($idArea !== null) {
            $where[] = 'u.id_area = :area';
            $parametros[':area'] = $idArea;
        }
        if ($estado === 'activo' || $estado === 'suspendido') {
            $where[] = 'u.activo = :activo';
            $parametros[':activo'] = $estado === 'activo' ? 1 : 0;
        }
        $condicion = implode(' AND ', $where);

        $total = $this->conexion->prepare("SELECT COUNT(*) FROM usuario u WHERE $condicion");
        $total->execute($parametros);

        $sql = "SELECT u.id_usuario, u.cedula, u.nombre, u.apellido, u.email, u.activo, u.id_area, a.nombre AS area,
                       u.ultimo_acceso, u.bloqueado_hasta,
                       (SELECT GROUP_CONCAT(r.nombre_rol ORDER BY r.nombre_rol SEPARATOR ', ')
                          FROM usuario_rol ur INNER JOIN rol r ON r.id_rol = ur.id_rol
                         WHERE ur.id_usuario = u.id_usuario AND ur.fecha_revocacion IS NULL
                           AND ur.vigente_desde <= NOW() AND (ur.vigente_hasta IS NULL OR ur.vigente_hasta > NOW())) AS roles
                  FROM usuario u LEFT JOIN area a ON a.id_area = u.id_area
                 WHERE $condicion
                 ORDER BY u.apellido, u.nombre
                 LIMIT :lim OFFSET :off";
        $consulta = $this->conexion->prepare($sql);
        foreach ($parametros as $k => $v) {
            $consulta->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $consulta->bindValue(':lim', $porPagina, PDO::PARAM_INT);
        $consulta->bindValue(':off', max(0, ($pagina - 1) * $porPagina), PDO::PARAM_INT);
        $consulta->execute();

        return ['filas' => $consulta->fetchAll(), 'total' => (int) $total->fetchColumn()];
    }

    /** Usuarios activos que tienen un permiso vigente (p. ej. personal de traslado). */
    public function listarConPermiso(string $codigoPermiso): array
    {
        $consulta = $this->conexion->prepare(
            'SELECT DISTINCT u.id_usuario, u.nombre, u.apellido
               FROM usuario u
               INNER JOIN usuario_rol ur ON ur.id_usuario = u.id_usuario AND ur.fecha_revocacion IS NULL
                      AND ur.vigente_desde <= NOW() AND (ur.vigente_hasta IS NULL OR ur.vigente_hasta > NOW())
               INNER JOIN rol r ON r.id_rol = ur.id_rol AND r.activo = 1
               INNER JOIN rol_permiso rp ON rp.id_rol = r.id_rol
               INNER JOIN permiso p ON p.id_permiso = rp.id_permiso AND p.codigo = :p
              WHERE u.activo = 1
              ORDER BY u.apellido, u.nombre'
        );
        $consulta->execute([':p' => $codigoPermiso]);
        return $consulta->fetchAll();
    }

    public function tienePermisoVigente(int $idUsuario, string $codigoPermiso): bool
    {
        foreach ($this->listarConPermiso($codigoPermiso) as $u) {
            if ((int) $u['id_usuario'] === $idUsuario) {
                return true;
            }
        }
        return false;
    }

    // ------------------------------------------------------------------
    // Alta y edición
    // ------------------------------------------------------------------

    public function crear(array $d): int
    {
        $consulta = $this->conexion->prepare(
            'INSERT INTO usuario (cedula, contrasena, nombre, apellido, email, activo, id_area, fecha_alta, debe_cambiar_contrasena)
             VALUES (:cedula, :contrasena, :nombre, :apellido, :email, 1, :area, NOW(), :cambiar)'
        );
        $consulta->bindValue(':cedula', $d['cedula']);
        $consulta->bindValue(':contrasena', password_hash($d['contrasena'], PASSWORD_DEFAULT));
        $consulta->bindValue(':nombre', $d['nombre']);
        $consulta->bindValue(':apellido', $d['apellido']);
        $consulta->bindValue(':email', $d['email'] ?? null);
        $consulta->bindValue(':area', $d['id_area'] ?? null, ($d['id_area'] ?? null) === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $consulta->bindValue(':cambiar', !empty($d['debe_cambiar_contrasena']) ? 1 : 0, PDO::PARAM_INT);
        $consulta->execute();
        return (int) $this->conexion->lastInsertId();
    }

    public function actualizarDatos(int $idUsuario, array $d): void
    {
        $campos = ['nombre = :nombre', 'apellido = :apellido', 'email = :email', 'id_area = :area'];
        $parametros = [':nombre' => $d['nombre'], ':apellido' => $d['apellido'], ':email' => $d['email'], ':area' => $d['id_area'], ':u' => $idUsuario];
        if (!empty($d['contrasena'])) {
            $campos[] = 'contrasena = :clave';
            $campos[] = 'debe_cambiar_contrasena = 1';
            $parametros[':clave'] = password_hash($d['contrasena'], PASSWORD_DEFAULT);
        }
        $campos[] = 'version_permisos = version_permisos + 1';
        $this->conexion->prepare('UPDATE usuario SET ' . implode(', ', $campos) . ' WHERE id_usuario = :u')->execute($parametros);
    }

    public function cambiarContrasenaPropia(int $idUsuario, string $nueva): void
    {
        $this->conexion->prepare('UPDATE usuario SET contrasena = :h, debe_cambiar_contrasena = 0 WHERE id_usuario = :u')
            ->execute([':h' => password_hash($nueva, PASSWORD_DEFAULT), ':u' => $idUsuario]);
    }

    public function verificarContrasena(int $idUsuario, string $clave): bool
    {
        $c = $this->conexion->prepare('SELECT contrasena FROM usuario WHERE id_usuario = :u');
        $c->execute([':u' => $idUsuario]);
        $hash = $c->fetchColumn();
        return is_string($hash) && password_verify($clave, $hash);
    }

    /** Suspende o reactiva. Incrementa la versión: la sesión abierta se cierra en el próximo request. */
    public function cambiarEstado(int $idUsuario, bool $activo, ?string $motivo): void
    {
        $this->conexion->prepare(
            'UPDATE usuario SET activo = :a, motivo_estado = :m, version_permisos = version_permisos + 1,
                    intentos_fallidos = 0, bloqueado_hasta = IF(:a2 = 1, NULL, bloqueado_hasta)
              WHERE id_usuario = :u'
        )->execute([':a' => $activo ? 1 : 0, ':a2' => $activo ? 1 : 0, ':m' => $motivo, ':u' => $idUsuario]);
    }

    // ------------------------------------------------------------------
    // Roles y asignaciones
    // ------------------------------------------------------------------

    public function obtenerRolesDisponibles(): array
    {
        return $this->conexion->query('SELECT id_rol, codigo, nombre_rol, descripcion FROM rol WHERE activo = 1 ORDER BY nombre_rol')->fetchAll();
    }

    /** Asignaciones del usuario (vigentes, futuras, vencidas y revocadas). */
    public function asignaciones(int $idUsuario): array
    {
        $consulta = $this->conexion->prepare(
            "SELECT ur.id_asignacion, ur.id_rol, r.codigo, r.nombre_rol, ur.id_area, a.nombre AS area,
                    ur.vigente_desde, ur.vigente_hasta, ur.motivo, ur.fecha_revocacion,
                    CONCAT(uo.nombre, ' ', uo.apellido) AS otorgado_por,
                    CONCAT(ure.nombre, ' ', ure.apellido) AS revocado_por,
                    CASE WHEN ur.fecha_revocacion IS NOT NULL THEN 'revocada'
                         WHEN ur.vigente_desde > NOW() THEN 'futura'
                         WHEN ur.vigente_hasta IS NOT NULL AND ur.vigente_hasta <= NOW() THEN 'vencida'
                         ELSE 'vigente' END AS situacion
               FROM usuario_rol ur
               INNER JOIN rol r ON r.id_rol = ur.id_rol
               LEFT JOIN area a ON a.id_area = ur.id_area
               LEFT JOIN usuario uo ON uo.id_usuario = ur.otorgado_por
               LEFT JOIN usuario ure ON ure.id_usuario = ur.revocado_por
              WHERE ur.id_usuario = :u
              ORDER BY (ur.fecha_revocacion IS NULL) DESC, r.nombre_rol"
        );
        $consulta->execute([':u' => $idUsuario]);
        return $consulta->fetchAll();
    }

    public function buscarAsignacion(int $idAsignacion): array|false
    {
        $consulta = $this->conexion->prepare(
            'SELECT ur.*, r.codigo, r.nombre_rol FROM usuario_rol ur INNER JOIN rol r ON r.id_rol = ur.id_rol WHERE ur.id_asignacion = :a'
        );
        $consulta->execute([':a' => $idAsignacion]);
        return $consulta->fetch();
    }

    /** ¿Ya tiene ese rol (en esa área) vigente o futuro? Evita duplicados. */
    public function existeAsignacionActiva(int $idUsuario, int $idRol, ?int $idArea): bool
    {
        $consulta = $this->conexion->prepare(
            'SELECT COUNT(*) FROM usuario_rol
              WHERE id_usuario = :u AND id_rol = :r AND fecha_revocacion IS NULL
                AND (vigente_hasta IS NULL OR vigente_hasta > NOW())
                AND ' . ($idArea === null ? 'id_area IS NULL' : 'id_area = :area')
        );
        $p = [':u' => $idUsuario, ':r' => $idRol];
        if ($idArea !== null) {
            $p[':area'] = $idArea;
        }
        $consulta->execute($p);
        return (int) $consulta->fetchColumn() > 0;
    }

    public function otorgarRol(int $idUsuario, int $idRol, ?int $idArea, ?string $desde, ?string $hasta, int $otorgadoPor, ?string $motivo): int
    {
        $consulta = $this->conexion->prepare(
            'INSERT INTO usuario_rol (id_usuario, id_rol, id_area, vigente_desde, vigente_hasta, otorgado_por, motivo)
             VALUES (:u, :r, :area, COALESCE(:desde, NOW()), :hasta, :por, :m)'
        );
        $consulta->bindValue(':u', $idUsuario, PDO::PARAM_INT);
        $consulta->bindValue(':r', $idRol, PDO::PARAM_INT);
        $consulta->bindValue(':area', $idArea, $idArea === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $consulta->bindValue(':desde', $desde);
        $consulta->bindValue(':hasta', $hasta);
        $consulta->bindValue(':por', $otorgadoPor, PDO::PARAM_INT);
        $consulta->bindValue(':m', $motivo);
        $consulta->execute();
        $id = (int) $this->conexion->lastInsertId();
        Autorizacion::invalidar($idUsuario);
        return $id;
    }

    public function revocarAsignacion(int $idAsignacion, int $revocadoPor, ?string $motivo): void
    {
        $this->conexion->prepare(
            "UPDATE usuario_rol SET fecha_revocacion = NOW(), revocado_por = :por,
                    motivo = CONCAT(COALESCE(motivo, ''), ' | Revocada: ', :m)
              WHERE id_asignacion = :a AND fecha_revocacion IS NULL"
        )->execute([':por' => $revocadoPor, ':m' => $motivo ?? 'sin motivo', ':a' => $idAsignacion]);
    }

    /** Cantidad de administradores generales activos con asignación vigente (protección del último). */
    public function contarAdministradoresGenerales(): int
    {
        return (int) $this->conexion->query(
            "SELECT COUNT(DISTINCT u.id_usuario) FROM usuario u
               INNER JOIN usuario_rol ur ON ur.id_usuario = u.id_usuario AND ur.fecha_revocacion IS NULL
                      AND ur.vigente_desde <= NOW() AND (ur.vigente_hasta IS NULL OR ur.vigente_hasta > NOW())
               INNER JOIN rol r ON r.id_rol = ur.id_rol AND r.codigo = 'ADMIN_GENERAL'
              WHERE u.activo = 1"
        )->fetchColumn();
    }

    /** Códigos de permisos que incluye un rol. */
    public function permisosDeRol(int $idRol): array
    {
        $consulta = $this->conexion->prepare('SELECT p.codigo FROM rol_permiso rp INNER JOIN permiso p ON p.id_permiso = rp.id_permiso WHERE rp.id_rol = :r');
        $consulta->execute([':r' => $idRol]);
        return $consulta->fetchAll(PDO::FETCH_COLUMN);
    }

    public function listarAreas(bool $soloActivas = true): array
    {
        return $this->conexion->query('SELECT id_area, nombre, activo FROM area' . ($soloActivas ? ' WHERE activo = 1' : '') . ' ORDER BY nombre')->fetchAll();
    }
}
