<?php
/*
 * Encuestas de satisfacción por documento (anónimas: no se guarda ningún dato personal,
 * IP ni identificador de sesión).
 *
 * V2: estadísticas por PERÍODO (intervalo semiabierto [desde, hasta) sobre fecha_hora, que usa
 * el índice), serie temporal, comparación con el período anterior, desgloses con UMBRAL MÍNIMO
 * de respuestas (protege el anonimato) y moderación de comentarios.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Conexion BD/conexion.php';
require_once __DIR__ . '/../../Servicios Comunes/Configuracion/Fechas.php';

class EncuestaModelo
{
    public const OPCIONES_UTILIDAD = ['muy_util', 'si', 'regular', 'no', 'para_nada'];
    public const ETIQUETAS_UTILIDAD = ['muy_util' => 'Sí, muy útil', 'si' => 'Sí', 'regular' => 'Regular', 'no' => 'No', 'para_nada' => 'Para nada útil'];
    public const LARGO_MAXIMO_COMENTARIO = 500;

    private PDO $conexion;

    public function __construct()
    {
        $this->conexion = Conexion::obtenerConexion();
    }

    public function guardar(int $idDocumento, int $idCategoria, int $calificacionAcceso, string $utilidad, ?string $comentario): int
    {
        $consulta = $this->conexion->prepare(
            'INSERT INTO encuesta_documento (id_documento, id_categoria, calificacion_acceso, utilidad, comentario)
             VALUES (:d, :c, :cal, :u, :co)'
        );
        $consulta->bindValue(':d', $idDocumento, PDO::PARAM_INT);
        $consulta->bindValue(':c', $idCategoria, PDO::PARAM_INT);
        $consulta->bindValue(':cal', $calificacionAcceso, PDO::PARAM_INT);
        $consulta->bindValue(':u', $utilidad);
        $consulta->bindValue(':co', $comentario, $comentario === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $consulta->execute();
        return (int) $this->conexion->lastInsertId();
    }

    // ------------------------------------------------------------------
    // Período
    // ------------------------------------------------------------------

    /**
     * Interpreta el filtro de período. Siempre devuelve un intervalo semiabierto [desde, hasta).
     * tipo: anio (anio=2026) | mes (mes=2026-11) | semana (semana=2026-W48, ISO lunes a domingo) | rango (desde, hasta inclusive).
     * @return array{tipo:string, desde:DateTimeImmutable, hasta:DateTimeImmutable, etiqueta:string, valores:array}
     */
    public static function periodo(array $q): array
    {
        $hoy = new DateTimeImmutable('today');
        $min = Fechas::inicioSistema();
        $tipo = in_array($q['tipo'] ?? '', ['anio', 'mes', 'semana', 'rango'], true) ? $q['tipo'] : 'rango';
        $valores = [];
        switch ($tipo) {
            case 'anio':
                $anio = preg_match('/^\d{4}$/', (string) ($q['anio'] ?? '')) ? (int) $q['anio'] : (int) $hoy->format('Y');
                $anio = max((int) $min->format('Y'), min((int) $hoy->format('Y'), $anio));
                $desde = new DateTimeImmutable("$anio-01-01");
                $hasta = $desde->modify('+1 year');
                $etiqueta = "Año $anio";
                $valores['anio'] = $anio;
                break;
            case 'mes':
                $mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($q['mes'] ?? '')) ? $q['mes'] : $hoy->format('Y-m');
                $desde = Fechas::acotar(new DateTimeImmutable("$mes-01"), $min->modify('first day of this month'), $hoy->modify('first day of this month'));
                $hasta = $desde->modify('+1 month');
                $etiqueta = 'Mes ' . $desde->format('m/Y');
                $valores['mes'] = $desde->format('Y-m');
                break;
            case 'semana':
                if (preg_match('/^(\d{4})-W(0[1-9]|[1-4]\d|5[0-3])$/', (string) ($q['semana'] ?? ''), $m)) {
                    $desde = $hoy->setISODate((int) $m[1], (int) $m[2], 1);
                } else {
                    $desde = $hoy->modify('monday this week');
                }
                $desde = Fechas::acotar($desde, $min->modify('monday this week'), $hoy->modify('monday this week'));
                $hasta = $desde->modify('+7 days');
                $etiqueta = 'Semana del ' . $desde->format('d/m/Y') . ' al ' . $hasta->modify('-1 day')->format('d/m/Y');
                $valores['semana'] = $desde->format('o-\WW');
                break;
            default:
                [$d, $h] = Fechas::rangoConsulta(is_string($q['desde'] ?? null) ? $q['desde'] : null, is_string($q['hasta'] ?? null) ? $q['hasta'] : null,
                    Fechas::acotar($hoy->modify('first day of this month')->modify('-11 months'), $min, $hoy));
                $desde = new DateTimeImmutable($d);
                $hasta = (new DateTimeImmutable($h))->modify('+1 day');
                $etiqueta = 'Del ' . $desde->format('d/m/Y') . ' al ' . $hasta->modify('-1 day')->format('d/m/Y');
                $valores['desde'] = $desde->format('Y-m-d');
                $valores['hasta'] = $hasta->modify('-1 day')->format('Y-m-d');
        }
        return ['tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta, 'etiqueta' => $etiqueta, 'valores' => $valores];
    }

    /** WHERE común: período + categoría + documento opcionales. */
    private function filtro(array $f, array &$p, string $alias = 'e'): string
    {
        $w = ["$alias.fecha_hora >= :f_desde", "$alias.fecha_hora < :f_hasta"];
        $p[':f_desde'] = $f['desde']->format('Y-m-d H:i:s');
        $p[':f_hasta'] = $f['hasta']->format('Y-m-d H:i:s');
        if (!empty($f['id_categoria'])) {
            $w[] = "$alias.id_categoria = :f_cat";
            $p[':f_cat'] = (int) $f['id_categoria'];
        }
        if (!empty($f['id_documento'])) {
            $w[] = "$alias.id_documento = :f_doc";
            $p[':f_doc'] = (int) $f['id_documento'];
        }
        return implode(' AND ', $w);
    }

    public function resumen(array $f): array
    {
        $p = [];
        $c = $this->conexion->prepare(
            "SELECT COUNT(*) AS total, AVG(calificacion_acceso) AS promedio,
                    COALESCE(SUM(utilidad IN ('muy_util','si')), 0) AS utiles,
                    COALESCE(SUM(comentario IS NOT NULL), 0) AS con_comentario
               FROM encuesta_documento e WHERE " . $this->filtro($f, $p)
        );
        $c->execute($p);
        $r = $c->fetch();
        return ['total' => (int) $r['total'], 'promedio' => $r['promedio'] === null ? null : (float) $r['promedio'], 'utiles' => (int) $r['utiles'], 'con_comentario' => (int) $r['con_comentario']];
    }

    public function distribucionCalificacion(array $f): array
    {
        $p = [];
        $c = $this->conexion->prepare('SELECT calificacion_acceso, COUNT(*) n FROM encuesta_documento e WHERE ' . $this->filtro($f, $p) . ' GROUP BY calificacion_acceso');
        $c->execute($p);
        $d = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        foreach ($c->fetchAll() as $r) {
            $d[(int) $r['calificacion_acceso']] = (int) $r['n'];
        }
        return $d;
    }

    public function distribucionUtilidad(array $f): array
    {
        $p = [];
        $c = $this->conexion->prepare('SELECT utilidad, COUNT(*) n FROM encuesta_documento e WHERE ' . $this->filtro($f, $p) . ' GROUP BY utilidad');
        $c->execute($p);
        $d = array_fill_keys(self::OPCIONES_UTILIDAD, 0);
        foreach ($c->fetchAll() as $r) {
            if (isset($d[$r['utilidad']])) {
                $d[$r['utilidad']] = (int) $r['n'];
            }
        }
        return $d;
    }

    /**
     * Serie temporal con TODOS los intervalos del período (incluye los vacíos).
     * Granularidad: día si el período tiene hasta 62 días; mes en otro caso.
     */
    public function serie(array $f): array
    {
        $dias = $f['desde']->diff($f['hasta'])->days;
        $porDia = $dias <= 62;
        $formato = $porDia ? '%Y-%m-%d' : '%Y-%m';
        $p = [];
        $c = $this->conexion->prepare(
            "SELECT DATE_FORMAT(e.fecha_hora, '$formato') AS clave, COUNT(*) n, AVG(e.calificacion_acceso) prom,
                    SUM(e.utilidad IN ('muy_util','si')) utiles
               FROM encuesta_documento e WHERE " . $this->filtro($f, $p) . ' GROUP BY clave'
        );
        $c->execute($p);
        $datos = [];
        foreach ($c->fetchAll() as $r) {
            $datos[$r['clave']] = $r;
        }
        $serie = [];
        $paso = $porDia ? '+1 day' : '+1 month';
        $cursor = $porDia ? $f['desde'] : $f['desde']->modify('first day of this month');
        while ($cursor < $f['hasta']) {
            $clave = $cursor->format($porDia ? 'Y-m-d' : 'Y-m');
            $r = $datos[$clave] ?? null;
            $serie[] = [
                'clave' => $clave,
                'etiqueta' => $porDia ? $cursor->format('d/m') : $cursor->format('m/Y'),
                'n' => $r ? (int) $r['n'] : 0,
                'promedio' => $r ? (float) $r['prom'] : null,
                'utiles' => $r ? (int) $r['utiles'] : 0,
            ];
            $cursor = $cursor->modify($paso);
        }
        return ['granularidad' => $porDia ? 'día' : 'mes', 'puntos' => $serie];
    }

    /** Resultado por categoría o por documento (para el ranking). */
    public function desglose(array $f, string $por): array
    {
        $p = [];
        if ($por === 'categoria') {
            $sql = "SELECT c.id_categoria AS id, c.nombre_categoria AS nombre, COUNT(*) total, AVG(e.calificacion_acceso) promedio,
                           SUM(e.utilidad IN ('muy_util','si')) utiles
                      FROM encuesta_documento e INNER JOIN categoria c ON c.id_categoria = e.id_categoria
                     WHERE " . $this->filtro($f, $p) . ' GROUP BY c.id_categoria, c.nombre_categoria ORDER BY total DESC';
        } else {
            $sql = "SELECT d.id_documento AS id, d.titulo AS nombre, COUNT(*) total, AVG(e.calificacion_acceso) promedio,
                           SUM(e.utilidad IN ('muy_util','si')) utiles
                      FROM encuesta_documento e INNER JOIN documento d ON d.id_documento = e.id_documento
                     WHERE " . $this->filtro($f, $p) . ' GROUP BY d.id_documento, d.titulo ORDER BY total DESC';
        }
        $c = $this->conexion->prepare($sql);
        $c->execute($p);
        return $c->fetchAll();
    }

    /** Comentarios recientes del período (pocos, para el tablero). Fecha reducida a mes/año. */
    public function comentarios(array $f, int $limite, bool $incluirOcultos): array
    {
        return $this->comentariosPagina($f, $incluirOcultos, max(1, min(50, $limite)), 0);
    }

    /**
     * Página de comentarios resuelta EN SQL (LIMIT/OFFSET sobre idx_encuesta_comentarios):
     * nunca se traen todos los comentarios a PHP. Orden cronológico descendente estable.
     */
    public function comentariosPagina(array $f, bool $incluirOcultos, int $porPagina, int $offset): array
    {
        $p = [];
        $w = 'e.tiene_comentario = 1 AND ' . $this->filtro($f, $p) . ($incluirOcultos ? '' : ' AND e.comentario_oculto = 0');
        // "Deferred join": el OFFSET se recorre solo sobre el índice (ids), y luego se leen
        // únicamente las filas completas de la página (evita leer miles de comentarios en páginas profundas).
        $c = $this->conexion->prepare(
            "SELECT e.id_encuesta, e.comentario, e.calificacion_acceso, e.utilidad, e.comentario_oculto,
                    DATE_FORMAT(e.fecha_hora, '%m/%Y') AS periodo, d.titulo
               FROM (SELECT e.id_encuesta FROM encuesta_documento e
                      WHERE $w
                      ORDER BY e.fecha_hora DESC, e.id_encuesta DESC
                      LIMIT :lim OFFSET :off) pagina
               INNER JOIN encuesta_documento e ON e.id_encuesta = pagina.id_encuesta
               INNER JOIN documento d ON d.id_documento = e.id_documento
              ORDER BY e.fecha_hora DESC, e.id_encuesta DESC"
        );
        foreach ($p as $k => $v) {
            $c->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $c->bindValue(':lim', max(1, min(100, $porPagina)), PDO::PARAM_INT);
        $c->bindValue(':off', max(0, $offset), PDO::PARAM_INT);
        $c->execute();
        return $c->fetchAll();
    }

    /** Cantidad de comentarios que cumplen los filtros (para la paginación). */
    public function contarComentarios(array $f, bool $incluirOcultos): int
    {
        $p = [];
        $w = 'e.tiene_comentario = 1 AND ' . $this->filtro($f, $p) . ($incluirOcultos ? '' : ' AND e.comentario_oculto = 0');
        $c = $this->conexion->prepare("SELECT COUNT(*) FROM encuesta_documento e WHERE $w");
        $c->execute($p);
        return (int) $c->fetchColumn();
    }

    public function moderarComentario(int $idEncuesta, bool $ocultar): bool
    {
        $c = $this->conexion->prepare('UPDATE encuesta_documento SET comentario_oculto = :o WHERE id_encuesta = :i AND comentario IS NOT NULL');
        $c->execute([':o' => $ocultar ? 1 : 0, ':i' => $idEncuesta]);
        return $c->rowCount() > 0;
    }

    /** Documentos públicos con su estado de encuesta y cantidad de respuestas. */
    public function documentosConEncuesta(): array
    {
        return $this->conexion->query(
            "SELECT d.id_documento, d.titulo, d.activo, d.encuesta_habilitada, c.nombre_categoria,
                    (SELECT COUNT(*) FROM encuesta_documento e WHERE e.id_documento = d.id_documento) AS respuestas,
                    (SELECT MAX(e.fecha_hora) FROM encuesta_documento e WHERE e.id_documento = d.id_documento) AS ultima
               FROM documento d INNER JOIN categoria c ON c.id_categoria = d.id_categoria
              WHERE d.confidencial = 0 ORDER BY d.activo DESC, d.titulo"
        )->fetchAll();
    }

    public function categoriasConRespuestas(): array
    {
        return $this->conexion->query(
            'SELECT DISTINCT c.id_categoria, c.nombre_categoria FROM encuesta_documento e INNER JOIN categoria c ON c.id_categoria = e.id_categoria ORDER BY c.nombre_categoria'
        )->fetchAll();
    }
}
