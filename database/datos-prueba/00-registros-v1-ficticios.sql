-- DATOS FICTICIOS — SOLO PARA EL ENTORNO DE PRUEBA V2.
-- Simulan registros creados con la V1 (antes de migrar) para verificar que la
-- migración conserva el historial y no inventa aprobaciones.
INSERT INTO usuario (cedula, contrasena, nombre, apellido, email, activo) VALUES
 ('19000001', '$2y$10$bQHP3R2bHe5VgdxJ3WwRZuwBzPgg0y4Ny4SypXDDElrLrlgJcmgs6', 'Legado', 'UsuarioBasico', 'legado.basico@prueba.invalid', TRUE);
INSERT INTO usuario_rol (id_usuario, id_rol)
 SELECT u.id_usuario, r.id_rol FROM usuario u, rol r WHERE u.cedula = '19000001' AND r.nombre_rol = 'Usuario Básico';

INSERT INTO paciente (ci, nombre, apellido) VALUES
 ('90000001', 'Paciente', 'Ficticio Uno'), ('90000002', 'Paciente', 'Ficticio Dos'), ('90000003', 'Paciente', 'Ficticio Tres');

INSERT INTO ruta (id_origen, id_destino) VALUES (1, 2);

-- Cuatro traslados V1: Solicitado, Vehículo Asignado, Completado y Cancelado
INSERT INTO solicitud_traslado (ci_paciente, id_tipo_elemento, id_origen, id_destino, id_canal, id_usuario_solicita, estado_solicitud) VALUES
 ('90000001', 1, 1, 2, 1, 1, 'Solicitado'),
 ('90000002', 2, 1, 2, 1, 1, 'Vehículo Asignado'),
 ('90000003', 3, 2, 1, 1, 1, 'Completado'),
 ('90000001', 3, 1, 2, 1, 1, 'Cancelado');

INSERT INTO traslado (id_solicitud, id_vehiculo, id_chofer, id_ruta, hora_prevista, hora_real, hora_retorno) VALUES
 (1, NULL, NULL, 1, DATE_ADD(CURDATE(), INTERVAL 1 DAY) + INTERVAL 9 HOUR, NULL, NULL),
 (2, 2,    1,    1, DATE_ADD(CURDATE(), INTERVAL 1 DAY) + INTERVAL 11 HOUR, NULL, NULL),
 (3, 1,    1,    1, DATE_SUB(CURDATE(), INTERVAL 3 DAY) + INTERVAL 10 HOUR, DATE_SUB(CURDATE(), INTERVAL 3 DAY) + INTERVAL 10 HOUR, DATE_SUB(CURDATE(), INTERVAL 3 DAY) + INTERVAL 12 HOUR),
 (4, NULL, NULL, 1, DATE_SUB(CURDATE(), INTERVAL 2 DAY) + INTERVAL 9 HOUR, NULL, NULL);

INSERT INTO historial_estado (id_traslado, id_estado, id_usuario, fecha_hora) VALUES
 (1, 1, 1, NOW() - INTERVAL 2 DAY),
 (2, 1, 1, NOW() - INTERVAL 2 DAY), (2, 2, 1, NOW() - INTERVAL 1 DAY),
 (3, 1, 1, NOW() - INTERVAL 5 DAY), (3, 2, 1, NOW() - INTERVAL 4 DAY), (3, 3, 1, NOW() - INTERVAL 3 DAY), (3, 4, 1, NOW() - INTERVAL 3 DAY),
 (4, 1, 1, NOW() - INTERVAL 4 DAY), (4, 5, 1, NOW() - INTERVAL 3 DAY);
