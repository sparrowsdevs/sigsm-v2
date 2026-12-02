-- Reversión de 0003 (se pierden reservas, indisponibilidades e historial de unidades)
DROP TABLE vehiculo_historial;
DROP TABLE reserva_vehiculo;
DROP TABLE vehiculo_indisponibilidad;
ALTER TABLE vehiculo
    DROP FOREIGN KEY fk_vehiculo_estado, DROP FOREIGN KEY fk_vehiculo_usuario,
    DROP INDEX uq_vehiculo_matricula, DROP INDEX uq_vehiculo_identificador;
ALTER TABLE vehiculo
    DROP COLUMN identificador_interno, DROP COLUMN id_estado_operativo, DROP COLUMN estado_limpieza,
    DROP COLUMN observaciones, DROP COLUMN activo, DROP COLUMN fecha_actualizacion, DROP COLUMN actualizado_por;
DROP TABLE vehiculo_estado_operativo;
