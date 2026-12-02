ALTER TABLE encuesta_documento
    DROP FOREIGN KEY fk_encuesta_categoria, DROP INDEX idx_encuesta_doc_fecha, DROP INDEX idx_encuesta_cat_fecha;
ALTER TABLE encuesta_documento DROP COLUMN id_categoria, DROP COLUMN comentario_oculto;
ALTER TABLE documento DROP INDEX idx_documento_conf, DROP COLUMN confidencial, DROP COLUMN encuesta_habilitada;
