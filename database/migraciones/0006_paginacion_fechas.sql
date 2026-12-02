-- =====================================================================
-- 0006 — Rendimiento de listados que crecen (paginación SQL) y fecha de inicio del sistema.
-- Cambios aditivos; no modifica datos existentes.
-- =====================================================================

-- Comentarios de encuestas: columna generada (no se escribe desde la aplicación) e índices
-- que permiten filtrar "con comentario" + período y paginar sin recorrer toda la tabla.
ALTER TABLE encuesta_documento
    ADD COLUMN tiene_comentario TINYINT(1) AS (comentario IS NOT NULL) STORED,
    ADD INDEX idx_encuesta_comentarios (tiene_comentario, comentario_oculto, fecha_hora, id_encuesta),
    ADD INDEX idx_encuesta_doc_coment (id_documento, tiene_comentario, fecha_hora);

-- Historial de traslados: filtro por fecha solicitada
ALTER TABLE solicitud_traslado ADD INDEX idx_sol_fecha_solicitada (fecha_hora_solicitada);

-- Primera fecha admitida en filtros y consultas históricas (configurable)
INSERT INTO configuracion (clave, valor, tipo, descripcion)
SELECT 'sistema.fecha_inicio', '2025-01-01', 'texto', 'Primera fecha admitida en filtros y consultas históricas (AAAA-MM-DD).'
  FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM configuracion WHERE clave = 'sistema.fecha_inicio');
