DELETE FROM configuracion WHERE clave = 'sistema.fecha_inicio';
ALTER TABLE solicitud_traslado DROP INDEX idx_sol_fecha_solicitada;
ALTER TABLE encuesta_documento DROP INDEX idx_encuesta_comentarios, DROP INDEX idx_encuesta_doc_coment, DROP COLUMN tiene_comentario;
