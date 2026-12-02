<?php
/*
 * Autorización RBAC de S.I.G.S.M.
 *
 * - Roles combinables por usuario (usuario_rol), con área opcional y vigencia.
 * - Permisos atómicos "modulo.recurso.accion" (rol_permiso), cada uno con alcance
 *   de datos: propio < area < global.
 * - Una asignación CON área limita los permisos de ese rol a esa área
 *   (un "Gestor de traslados" asignado al área X solo gestiona lo del área X).
 * - Un permiso de alcance "area" en una asignación SIN área usa el área del usuario.
 * - El acceso a un módulo se DERIVA: se ve el módulo si se tiene al menos un permiso de él
 *   y el módulo está activo globalmente.
 *
 * Los permisos efectivos se guardan en sesión junto con usuario.version_permisos;
 * AuthController los recarga cuando la versión cambia o vence una delegación.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Conexion BD/conexion.php';

final class Autorizacion
{
    public const PROPIO = 'propio';
    public const AREA = 'area';
    public const GLOBAL = 'global';

    private const RANGO = [self::PROPIO => 1, self::AREA => 2, self::GLOBAL => 3];

    /**
     * Calcula los permisos efectivos de un usuario.
     * @return array{permisos: array<string, array{alcance:string, areas:int[]}>, roles: array, recalcular_en: ?string}
     */
    public static function calcular(int $idUsuario, ?int $idAreaUsuario): array
    {
        $pdo = Conexion::obtenerConexion();
        $consulta = $pdo->prepare(
            'SELECT p.codigo, rp.alcance, ur.id_area AS area_asignacion
               FROM usuario_rol ur
               INNER JOIN rol r ON r.id_rol = ur.id_rol AND r.activo = 1
               INNER JOIN rol_permiso rp ON rp.id_rol = r.id_rol
               INNER JOIN permiso p ON p.id_permiso = rp.id_permiso
               INNER JOIN modulo m ON m.id_modulo = p.id_modulo AND m.activo = 1
              WHERE ur.id_usuario = :u
                AND ur.fecha_revocacion IS NULL
                AND ur.vigente_desde <= NOW()
                AND (ur.vigente_hasta IS NULL OR ur.vigente_hasta > NOW())'
        );
        $consulta->execute([':u' => $idUsuario]);

        $permisos = [];
        foreach ($consulta->fetchAll() as $fila) {
            $alcance = $fila['alcance'];
            $areas = [];
            if ($fila['area_asignacion'] !== null) {
                // La asignación con área nunca da más que alcance de área
                if (self::RANGO[$alcance] > self::RANGO[self::AREA]) {
                    $alcance = self::AREA;
                }
                if ($alcance === self::AREA) {
                    $areas = [(int) $fila['area_asignacion']];
                }
            } elseif ($alcance === self::AREA) {
                if ($idAreaUsuario === null) {
                    $alcance = self::PROPIO; // sin área conocida no se puede ver "lo del área"
                } else {
                    $areas = [$idAreaUsuario];
                }
            }

            $codigo = $fila['codigo'];
            if (!isset($permisos[$codigo]) || self::RANGO[$alcance] > self::RANGO[$permisos[$codigo]['alcance']]) {
                $permisos[$codigo] = ['alcance' => $alcance, 'areas' => $areas];
            } elseif ($alcance === self::AREA && $permisos[$codigo]['alcance'] === self::AREA) {
                $permisos[$codigo]['areas'] = array_values(array_unique(array_merge($permisos[$codigo]['areas'], $areas)));
            }
        }
        foreach ($permisos as &$p) {
            if ($p['alcance'] !== self::AREA) {
                $p['areas'] = [];
            }
        }
        unset($p);

        // Roles vigentes (para mostrar) y próximo momento en que cambia una vigencia
        $roles = $pdo->prepare(
            'SELECT r.codigo, r.nombre_rol, a.nombre AS area, ur.vigente_hasta
               FROM usuario_rol ur INNER JOIN rol r ON r.id_rol = ur.id_rol
               LEFT JOIN area a ON a.id_area = ur.id_area
              WHERE ur.id_usuario = :u AND ur.fecha_revocacion IS NULL AND r.activo = 1
                AND ur.vigente_desde <= NOW() AND (ur.vigente_hasta IS NULL OR ur.vigente_hasta > NOW())
              ORDER BY r.nombre_rol'
        );
        $roles->execute([':u' => $idUsuario]);

        $proximo = $pdo->prepare(
            'SELECT MIN(x) FROM (
                SELECT vigente_hasta AS x FROM usuario_rol
                 WHERE id_usuario = :u1 AND fecha_revocacion IS NULL AND vigente_hasta > NOW()
                UNION ALL
                SELECT vigente_desde FROM usuario_rol
                 WHERE id_usuario = :u2 AND fecha_revocacion IS NULL AND vigente_desde > NOW()
             ) t'
        );
        $proximo->execute([':u1' => $idUsuario, ':u2' => $idUsuario]);

        return [
            'permisos' => $permisos,
            'roles' => $roles->fetchAll(),
            'recalcular_en' => $proximo->fetchColumn() ?: null,
        ];
    }

    /** Guarda en sesión el resultado de calcular(). */
    public static function cargarEnSesion(int $idUsuario, ?int $idAreaUsuario, int $version): void
    {
        $calculo = self::calcular($idUsuario, $idAreaUsuario);
        $_SESSION['permisos'] = $calculo['permisos'];
        $_SESSION['roles_vigentes'] = $calculo['roles'];
        $_SESSION['permisos_recalcular_en'] = $calculo['recalcular_en'];
        $_SESSION['permisos_version'] = $version;
        $_SESSION['id_area'] = $idAreaUsuario;
    }

    public static function puede(string $permiso): bool
    {
        return isset($_SESSION['permisos'][$permiso]);
    }

    /** true si tiene al menos uno de los permisos indicados. */
    public static function puedeAlguno(array $permisos): bool
    {
        foreach ($permisos as $p) {
            if (self::puede($p)) {
                return true;
            }
        }
        return false;
    }

    public static function alcance(string $permiso): ?string
    {
        return $_SESSION['permisos'][$permiso]['alcance'] ?? null;
    }

    /** @return int[] */
    public static function areas(string $permiso): array
    {
        return $_SESSION['permisos'][$permiso]['areas'] ?? [];
    }

    /** Módulos visibles (derivados de los permisos). */
    public static function modulos(): array
    {
        $modulos = [];
        foreach (array_keys($_SESSION['permisos'] ?? []) as $codigo) {
            $modulos[explode('.', $codigo)[0]] = true;
        }
        return array_keys($modulos);
    }

    /**
     * Condición SQL que limita filas según el alcance del permiso.
     * $colPropio: columna que identifica al usuario "dueño" (o expresión SQL completa con :yo).
     * $colArea: columna de área de la fila (null si la entidad no tiene área).
     * Devuelve "0 = 1" si no tiene el permiso.
     */
    public static function condicionAlcance(string $permiso, string $colPropio, ?string $colArea, array &$parametros, string $prefijo = 'alc'): string
    {
        $alcance = self::alcance($permiso);
        $yo = (int) ($_SESSION['id_usuario'] ?? 0);
        if ($alcance === null) {
            return '0 = 1';
        }
        if ($alcance === self::GLOBAL) {
            return '1 = 1';
        }
        $parametros[":{$prefijo}_yo"] = $yo;
        $propio = str_contains($colPropio, ':yo')
            ? str_replace(':yo', ":{$prefijo}_yo", $colPropio)
            : "$colPropio = :{$prefijo}_yo";
        if ($alcance === self::PROPIO || $colArea === null) {
            return "($propio)";
        }
        $marcas = [];
        foreach (self::areas($permiso) as $i => $idArea) {
            $marcas[] = ":{$prefijo}_a$i";
            $parametros[":{$prefijo}_a$i"] = $idArea;
        }
        return $marcas === [] ? "($propio)" : "($propio OR $colArea IN (" . implode(', ', $marcas) . '))';
    }

    /** Verifica en memoria si una fila (dueño y área) está dentro del alcance. */
    public static function dentroDeAlcance(string $permiso, ?int $idDueno, ?int $idArea): bool
    {
        $alcance = self::alcance($permiso);
        if ($alcance === null) {
            return false;
        }
        if ($alcance === self::GLOBAL) {
            return true;
        }
        if ($idDueno !== null && $idDueno === (int) ($_SESSION['id_usuario'] ?? 0)) {
            return true;
        }
        return $alcance === self::AREA && $idArea !== null && in_array($idArea, self::areas($permiso), true);
    }

    /** Incrementa la versión de permisos de un usuario: su sesión abierta los recargará en el próximo request. */
    public static function invalidar(int $idUsuario): void
    {
        $consulta = Conexion::obtenerConexion()->prepare('UPDATE usuario SET version_permisos = version_permisos + 1 WHERE id_usuario = :u');
        $consulta->execute([':u' => $idUsuario]);
    }
}
