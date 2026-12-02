-- Reversión de 0001. ATENCIÓN: se pierden las asignaciones de rol agregadas en V2
-- (se conservan solo las heredadas de V1) y la tabla de auditoría.
DROP TABLE auditoria;
DROP TABLE configuracion;

ALTER TABLE categoria DROP INDEX uq_categoria_nombre, DROP COLUMN activo;

-- Asignaciones V2 (no heredadas) se eliminan; se restaura la PK compuesta
DELETE FROM usuario_rol WHERE motivo IS NULL OR motivo <> 'Asignación heredada de V1';
ALTER TABLE usuario_rol
    DROP FOREIGN KEY fk_ur_area, DROP FOREIGN KEY fk_ur_otorgado, DROP FOREIGN KEY fk_ur_revocado,
    DROP CHECK chk_ur_vigencia, DROP INDEX idx_ur_vigencia;
ALTER TABLE usuario_rol
    DROP PRIMARY KEY,
    DROP COLUMN id_asignacion, DROP COLUMN id_area, DROP COLUMN vigente_desde, DROP COLUMN vigente_hasta,
    DROP COLUMN otorgado_por, DROP COLUMN motivo, DROP COLUMN revocado_por, DROP COLUMN fecha_revocacion,
    ADD PRIMARY KEY (id_usuario, id_rol);
ALTER TABLE usuario_rol DROP INDEX idx_ur_usuario;

ALTER TABLE usuario
    DROP FOREIGN KEY fk_usuario_area,
    DROP COLUMN id_area, DROP COLUMN version_permisos, DROP COLUMN intentos_fallidos, DROP COLUMN bloqueado_hasta,
    DROP COLUMN ultimo_acceso, DROP COLUMN fecha_alta, DROP COLUMN motivo_estado, DROP COLUMN debe_cambiar_contrasena;

DROP TABLE rol_permiso;

-- Roles V2 sin uso se eliminan; los dos heredados recuperan nombre original
DELETE FROM rol WHERE codigo NOT IN ('ADMIN_GENERAL', 'LECTOR_DOCUMENTOS') AND id_rol NOT IN (SELECT id_rol FROM usuario_rol);
UPDATE rol SET nombre_rol = 'Administrador', descripcion = 'Administrador del sistema con acceso total' WHERE codigo = 'ADMIN_GENERAL';
UPDATE rol SET nombre_rol = 'Usuario Básico', descripcion = 'Usuario regular del sistema' WHERE codigo = 'LECTOR_DOCUMENTOS';
ALTER TABLE rol DROP INDEX uq_rol_codigo, DROP INDEX uq_rol_nombre, DROP COLUMN codigo, DROP COLUMN activo, DROP COLUMN es_sistema;
ALTER TABLE rol MODIFY nombre_rol ENUM('Administrador','Usuario Básico') NOT NULL;

DROP TABLE area;
DROP TABLE permiso;
DROP TABLE modulo;
