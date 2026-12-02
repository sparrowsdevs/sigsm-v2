<?php
/*
 * Documentos: alta, listado, edición y borrado lógico (suspender/reactivar).
 * V2: marca de CONFIDENCIAL (nunca se listan en el repositorio público ni en el panel común)
 * y habilitación de la encuesta por documento.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Conexion BD/conexion.php';

class DocumentoModelo
{
    private PDO $conexion;

    public function __construct()
    {
        $this->conexion = Conexion::obtenerConexion();
    }

    private function sqlListado(): string
    {
        return "SELECT d.id_documento, d.titulo, d.descripcion, d.archivo_url, d.fecha_carga, d.fecha_modificacion, d.activo,
                       d.confidencial, d.encuesta_habilitada, d.id_categoria, c.nombre_categoria,
                       CONCAT(u.nombre, ' ', u.apellido) AS cargado_por
                  FROM documento d
                  INNER JOIN categoria c ON c.id_categoria = d.id_categoria
                  INNER JOIN usuario u ON u.id_usuario = d.id_usuario_carga";
    }

    /** Documentos activos NO confidenciales (panel del personal y repositorio público del QR). */
    public function listarActivos(): array
    {
        return $this->conexion->query($this->sqlListado() . ' WHERE d.activo = 1 AND d.confidencial = 0 ORDER BY d.fecha_carga DESC, d.id_documento DESC')->fetchAll();
    }

    /** Documentos confidenciales (solo para quien tiene permiso). */
    public function listarConfidenciales(bool $incluirSuspendidos): array
    {
        return $this->conexion->query($this->sqlListado() . ' WHERE d.confidencial = 1' . ($incluirSuspendidos ? '' : ' AND d.activo = 1') . ' ORDER BY d.fecha_carga DESC, d.id_documento DESC')->fetchAll();
    }

    /** Para la gestión: comunes y/o confidenciales según permisos. */
    public function listarParaGestion(bool $comunes, bool $confidenciales): array
    {
        $cond = [];
        if ($comunes) {
            $cond[] = 'd.confidencial = 0';
        }
        if ($confidenciales) {
            $cond[] = 'd.confidencial = 1';
        }
        if ($cond === []) {
            return [];
        }
        return $this->conexion->query($this->sqlListado() . ' WHERE ' . implode(' OR ', $cond) . ' ORDER BY d.fecha_carga DESC, d.id_documento DESC')->fetchAll();
    }

    public function buscarPorId(int $idDocumento): array|false
    {
        $consulta = $this->conexion->prepare(
            'SELECT id_documento, titulo, descripcion, archivo_url, id_categoria, activo, confidencial, encuesta_habilitada
               FROM documento WHERE id_documento = :id'
        );
        $consulta->execute([':id' => $idDocumento]);
        return $consulta->fetch();
    }

    public function crear(array $d): int
    {
        $consulta = $this->conexion->prepare(
            'INSERT INTO documento (titulo, descripcion, archivo_url, id_categoria, id_usuario_carga, activo, confidencial, encuesta_habilitada)
             VALUES (:titulo, :descripcion, :archivo, :categoria, :usuario, 1, :conf, :enc)'
        );
        $consulta->execute([
            ':titulo' => $d['titulo'], ':descripcion' => $d['descripcion'] ?? null, ':archivo' => $d['archivo_url'],
            ':categoria' => $d['id_categoria'], ':usuario' => $d['id_usuario_carga'], ':conf' => !empty($d['confidencial']) ? 1 : 0,
            ':enc' => !empty($d['confidencial']) ? 0 : 1,
        ]);
        return (int) $this->conexion->lastInsertId();
    }

    public function actualizar(int $idDocumento, array $d): bool
    {
        $consulta = $this->conexion->prepare(
            'UPDATE documento SET titulo = :titulo, descripcion = :descripcion, archivo_url = :archivo, id_categoria = :categoria,
                    confidencial = :conf, encuesta_habilitada = IF(:conf2 = 1, 0, encuesta_habilitada), fecha_modificacion = CURRENT_DATE()
              WHERE id_documento = :id'
        );
        return $consulta->execute([
            ':titulo' => $d['titulo'], ':descripcion' => $d['descripcion'] ?? null, ':archivo' => $d['archivo_url'],
            ':categoria' => $d['id_categoria'], ':conf' => !empty($d['confidencial']) ? 1 : 0, ':conf2' => !empty($d['confidencial']) ? 1 : 0, ':id' => $idDocumento,
        ]);
    }

    public function suspender(int $idDocumento): bool
    {
        return $this->actualizarEstado($idDocumento, false);
    }

    public function reactivar(int $idDocumento): bool
    {
        return $this->actualizarEstado($idDocumento, true);
    }

    public function cambiarEncuestaHabilitada(int $idDocumento, bool $habilitada): void
    {
        $this->conexion->prepare('UPDATE documento SET encuesta_habilitada = :h WHERE id_documento = :id AND confidencial = 0')
            ->execute([':h' => $habilitada ? 1 : 0, ':id' => $idDocumento]);
    }

    public function obtenerCategorias(): array
    {
        return $this->conexion->query('SELECT id_categoria, nombre_categoria FROM categoria WHERE activo = 1 ORDER BY nombre_categoria')->fetchAll();
    }

    private function actualizarEstado(int $idDocumento, bool $estado): bool
    {
        $consulta = $this->conexion->prepare('UPDATE documento SET activo = :activo WHERE id_documento = :id');
        return $consulta->execute([':activo' => $estado ? 1 : 0, ':id' => $idDocumento]);
    }
}
