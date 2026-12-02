-- Reversión de 0002. ATENCIÓN: elimina solicitudes creadas en V2 que no tengan
-- traslado (V1 exigía traslado por solicitud) y su historial; los registros V1 se conservan.
DROP TABLE entrega;
DROP TABLE solicitud_confidencial;

DELETE h FROM historial_estado h WHERE h.id_traslado IS NULL;
ALTER TABLE historial_estado
    DROP FOREIGN KEY fk_hist_traslado, DROP FOREIGN KEY fk_hist_solicitud, DROP FOREIGN KEY fk_hist_estado_sol,
    DROP INDEX idx_hist_solicitud;
DELETE FROM historial_estado WHERE id_estado IS NULL;
ALTER TABLE historial_estado DROP FOREIGN KEY historial_estado_ibfk_2;
ALTER TABLE historial_estado
    DROP COLUMN id_solicitud, DROP COLUMN id_estado_solicitud, DROP COLUMN estado_anterior, DROP COLUMN observacion,
    MODIFY id_traslado INT NOT NULL, MODIFY id_estado INT NOT NULL;
ALTER TABLE historial_estado
    ADD CONSTRAINT historial_estado_ibfk_1 FOREIGN KEY (id_traslado) REFERENCES traslado(id_traslado) ON DELETE CASCADE ON UPDATE CASCADE,
    ADD CONSTRAINT historial_estado_ibfk_2 FOREIGN KEY (id_estado) REFERENCES estado_traslado(id_estado) ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE traslado
    DROP FOREIGN KEY fk_traslado_estado, DROP INDEX idx_traslado_agenda,
    DROP COLUMN id_estado_actual, DROP COLUMN hora_fin_estimada, DROP COLUMN observaciones;
/* si-no-existe-indice traslado.idx_traslado_solicitud_rev */ ALTER TABLE traslado ADD INDEX idx_traslado_solicitud_rev (id_solicitud);
ALTER TABLE traslado DROP INDEX uq_traslado_solicitud;

DELETE s FROM solicitud_traslado s LEFT JOIN traslado t ON t.id_solicitud = s.id_solicitud WHERE t.id_traslado IS NULL;
UPDATE solicitud_traslado s
   SET estado_solicitud = COALESCE(estado_solicitud, 'Solicitado');
/* si-no-existe-indice solicitud_traslado.idx_sol_usuario_rev */ ALTER TABLE solicitud_traslado ADD INDEX idx_sol_usuario_rev (id_usuario_solicita);
ALTER TABLE solicitud_traslado
    DROP FOREIGN KEY fk_sol_tipo, DROP FOREIGN KEY fk_sol_area, DROP FOREIGN KEY fk_sol_prioridad,
    DROP FOREIGN KEY fk_sol_fecha_esp, DROP FOREIGN KEY fk_sol_estado, DROP FOREIGN KEY fk_sol_resuelve,
    DROP INDEX idx_sol_estado_fecha, DROP INDEX idx_sol_solicitante, DROP INDEX idx_sol_area;
ALTER TABLE solicitud_traslado
    DROP COLUMN fecha_creacion, DROP COLUMN id_tipo_traslado, DROP COLUMN id_area_solicitante, DROP COLUMN id_prioridad,
    DROP COLUMN fecha_hora_solicitada, DROP COLUMN con_retorno, DROP COLUMN detalle_carga, DROP COLUMN observaciones,
    DROP COLUMN contiene_confidencial, DROP COLUMN id_fecha_especial, DROP COLUMN nombre_fecha_especial,
    DROP COLUMN id_estado_solicitud, DROP COLUMN id_usuario_resuelve, DROP COLUMN fecha_resolucion,
    DROP COLUMN observacion_resolucion, DROP COLUMN origen_legacy,
    MODIFY estado_solicitud VARCHAR(50) NOT NULL;
-- ci_paciente / id_tipo_elemento quedan admitiendo NULL (revertirlos podría fallar con datos V2).

ALTER TABLE ubicacion
    DROP FOREIGN KEY fk_ubicacion_usuario, DROP INDEX idx_ubicacion_inst,
    DROP COLUMN es_institucional, DROP COLUMN calle, DROP COLUMN numero_puerta, DROP COLUMN esquina,
    DROP COLUMN localidad, DROP COLUMN referencia, DROP COLUMN activo, DROP COLUMN creado_por;

DROP TABLE calendario_especial;
DROP TABLE prioridad;
DROP TABLE tipo_traslado;

UPDATE estado_traslado SET nombre = 'Solicitado' WHERE codigo = 'POR_ASIGNAR';
UPDATE estado_traslado SET nombre = 'Vehículo Asignado' WHERE codigo = 'ASIGNADO';
UPDATE estado_traslado SET nombre = 'En Tránsito' WHERE codigo = 'EN_CURSO';
UPDATE estado_traslado SET nombre = 'Completado' WHERE codigo = 'FINALIZADO';
ALTER TABLE estado_traslado DROP INDEX uq_estado_traslado_codigo, DROP COLUMN codigo, DROP COLUMN es_final, DROP COLUMN orden;

DROP TABLE estado_solicitud;
