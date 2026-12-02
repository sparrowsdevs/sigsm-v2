-- =====================================================================
-- 0004 — Documentos confidenciales y encuestas (filtros temporales, moderación)
-- El anonimato de las encuestas se conserva: NO se agrega ningún identificador.
-- =====================================================================

ALTER TABLE documento
    ADD COLUMN confidencial        TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN encuesta_habilitada TINYINT(1) NOT NULL DEFAULT 1,
    ADD INDEX idx_documento_conf (confidencial, activo);

-- Copia de la categoría al momento de responder: las estadísticas históricas no cambian
-- si un documento se reclasifica. Para respuestas previas a V2 se usa la categoría vigente.
ALTER TABLE encuesta_documento
    ADD COLUMN id_categoria      INT        NULL,
    ADD COLUMN comentario_oculto TINYINT(1) NOT NULL DEFAULT 0,
    ADD CONSTRAINT fk_encuesta_categoria FOREIGN KEY (id_categoria) REFERENCES categoria(id_categoria) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD INDEX idx_encuesta_doc_fecha (id_documento, fecha_hora),
    ADD INDEX idx_encuesta_cat_fecha (id_categoria, fecha_hora);

UPDATE encuesta_documento e INNER JOIN documento d ON d.id_documento = e.id_documento
   SET e.id_categoria = d.id_categoria;
