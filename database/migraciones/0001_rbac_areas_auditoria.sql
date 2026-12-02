-- =====================================================================
-- 0001 — Control de acceso basado en roles (RBAC), áreas, configuración y auditoría
-- Compatible con MySQL 8.0 / 8.4. Cambios aditivos; conserva ids y datos existentes.
-- =====================================================================

-- Módulos del sistema (interruptor global: el acceso por usuario se DERIVA de los permisos)
CREATE TABLE modulo (
    id_modulo  INT AUTO_INCREMENT PRIMARY KEY,
    codigo     VARCHAR(40)  NOT NULL,
    nombre     VARCHAR(100) NOT NULL,
    activo     TINYINT(1)   NOT NULL DEFAULT 1,
    orden      INT          NOT NULL DEFAULT 0,
    CONSTRAINT uq_modulo_codigo UNIQUE (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permisos atómicos: modulo.recurso.accion
CREATE TABLE permiso (
    id_permiso      INT AUTO_INCREMENT PRIMARY KEY,
    codigo          VARCHAR(80)  NOT NULL,
    id_modulo       INT          NOT NULL,
    nombre          VARCHAR(150) NOT NULL,
    descripcion     VARCHAR(255) NULL,
    admite_alcance  TINYINT(1)   NOT NULL DEFAULT 0,
    CONSTRAINT uq_permiso_codigo UNIQUE (codigo),
    CONSTRAINT fk_permiso_modulo FOREIGN KEY (id_modulo) REFERENCES modulo(id_modulo)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Áreas organizativas del Hospital (la lista oficial la define el Hospital)
CREATE TABLE area (
    id_area      INT AUTO_INCREMENT PRIMARY KEY,
    nombre       VARCHAR(150) NOT NULL,
    descripcion  VARCHAR(255) NULL,
    activo       TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT uq_area_nombre UNIQUE (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Roles: ENUM -> VARCHAR (crear roles sin alterar el esquema). Se conservan los ids 1 y 2.
ALTER TABLE rol
    MODIFY nombre_rol VARCHAR(100) NOT NULL,
    ADD COLUMN codigo     VARCHAR(50) NULL AFTER id_rol,
    ADD COLUMN activo     TINYINT(1)  NOT NULL DEFAULT 1,
    ADD COLUMN es_sistema TINYINT(1)  NOT NULL DEFAULT 0;

-- Rol heredado "Administrador" -> Administrador general (mismo id, mismos usuarios)
UPDATE rol SET codigo = 'ADMIN_GENERAL', nombre_rol = 'Administrador general',
       descripcion = 'Administra usuarios, roles, asignaciones, catálogos, configuración y auditoría.', es_sistema = 1
 WHERE nombre_rol = 'Administrador';

-- Rol heredado "Usuario Básico" -> Lector de documentos (migración CONSERVADORA:
-- el acceso amplio que tenía en V1 a traslados y encuestas no se traslada automáticamente)
UPDATE rol SET codigo = 'LECTOR_DOCUMENTOS', nombre_rol = 'Lector de documentos',
       descripcion = 'Consulta el repositorio de documentos no confidenciales.', es_sistema = 1
 WHERE nombre_rol = 'Usuario Básico';

INSERT INTO rol (codigo, nombre_rol, descripcion, es_sistema)
SELECT v.codigo, v.nombre, v.descr, 1 FROM (
    SELECT 'SOLICITANTE' AS codigo, 'Solicitante de traslados' AS nombre, 'Crea solicitudes de traslado y consulta las propias.' AS descr
    UNION ALL SELECT 'GESTOR_TRASLADOS', 'Gestor de traslados', 'Aprueba o rechaza solicitudes, planifica y asigna traslados.'
    UNION ALL SELECT 'GESTOR_FLOTA', 'Gestor de flota', 'Administra vehículos, estados, limpieza e indisponibilidades.'
    UNION ALL SELECT 'PERSONAL_TRASLADO', 'Personal de traslado', 'Chofer o acompañante: inicia y finaliza los traslados asignados.'
    UNION ALL SELECT 'VISOR_CONFIDENCIAL', 'Visor de información confidencial', 'Accede al detalle de documentación confidencial (traslados y documentos).'
    UNION ALL SELECT 'GESTOR_DOCUMENTOS', 'Gestor de documentos', 'Carga, edita y suspende documentos no confidenciales.'
    UNION ALL SELECT 'ANALISTA_ENCUESTAS', 'Analista de encuestas', 'Consulta estadísticas y comentarios de encuestas.'
    UNION ALL SELECT 'ADMIN_ENCUESTAS', 'Administrador de encuestas', 'Habilita encuestas por documento y modera comentarios.'
    UNION ALL SELECT 'GESTOR_USUARIOS_AREA', 'Gestor de usuarios del área', 'Bloquea y reactiva usuarios de su área (p. ej. jefatura de enfermería).'
) v
WHERE NOT EXISTS (SELECT 1 FROM rol r WHERE r.codigo = v.codigo);

-- Cualquier otro rol preexistente sin código recibe uno derivado de su id
UPDATE rol SET codigo = CONCAT('ROL_', id_rol) WHERE codigo IS NULL;

ALTER TABLE rol
    MODIFY codigo VARCHAR(50) NOT NULL,
    ADD CONSTRAINT uq_rol_codigo UNIQUE (codigo),
    ADD CONSTRAINT uq_rol_nombre UNIQUE (nombre_rol);

-- Permisos de cada rol, con alcance de datos
CREATE TABLE rol_permiso (
    id_rol      INT NOT NULL,
    id_permiso  INT NOT NULL,
    alcance     ENUM('propio','area','global') NOT NULL DEFAULT 'global',
    PRIMARY KEY (id_rol, id_permiso),
    CONSTRAINT fk_rp_rol FOREIGN KEY (id_rol) REFERENCES rol(id_rol) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_rp_permiso FOREIGN KEY (id_permiso) REFERENCES permiso(id_permiso) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_rp_permiso (id_permiso)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuario: área, estado de bloqueo, control de intentos y versión de permisos
ALTER TABLE usuario
    ADD COLUMN id_area                 INT          NULL,
    ADD COLUMN version_permisos        INT          NOT NULL DEFAULT 1,
    ADD COLUMN intentos_fallidos       INT          NOT NULL DEFAULT 0,
    ADD COLUMN bloqueado_hasta         DATETIME     NULL,
    ADD COLUMN ultimo_acceso           DATETIME     NULL,
    ADD COLUMN fecha_alta              DATETIME     NULL,
    ADD COLUMN motivo_estado           VARCHAR(255) NULL,
    ADD COLUMN debe_cambiar_contrasena TINYINT(1)   NOT NULL DEFAULT 0,
    ADD CONSTRAINT fk_usuario_area FOREIGN KEY (id_area) REFERENCES area(id_area) ON DELETE RESTRICT ON UPDATE CASCADE;

-- Asignaciones de rol: ámbito por área, vigencia (delegación temporal) y revocación sin borrado.
-- Se necesita un índice propio en id_usuario antes de quitar la PK compuesta (lo usa la FK).
ALTER TABLE usuario_rol ADD INDEX idx_ur_usuario (id_usuario);

ALTER TABLE usuario_rol
    DROP PRIMARY KEY,
    ADD COLUMN id_asignacion    INT NOT NULL AUTO_INCREMENT FIRST,
    ADD PRIMARY KEY (id_asignacion),
    ADD COLUMN id_area          INT          NULL,
    ADD COLUMN vigente_desde    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN vigente_hasta    DATETIME     NULL,
    ADD COLUMN otorgado_por     INT          NULL,
    ADD COLUMN motivo           VARCHAR(255) NULL,
    ADD COLUMN revocado_por     INT          NULL,
    ADD COLUMN fecha_revocacion DATETIME     NULL,
    ADD CONSTRAINT fk_ur_area FOREIGN KEY (id_area) REFERENCES area(id_area) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_ur_otorgado FOREIGN KEY (otorgado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_ur_revocado FOREIGN KEY (revocado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT chk_ur_vigencia CHECK (vigente_hasta IS NULL OR vigente_hasta > vigente_desde),
    ADD INDEX idx_ur_vigencia (id_usuario, fecha_revocacion, vigente_hasta);

UPDATE usuario_rol SET vigente_desde = fecha_asignacion, motivo = 'Asignación heredada de V1';

-- Migración conservadora de usuarios históricos:
--  * ex "Usuario Básico": conservan lectura de documentos y reciben Solicitante (alcance propio).
--  * ex "Administrador": conservan la gestión de documentos que ya tenían.
INSERT INTO usuario_rol (id_usuario, id_rol, motivo)
SELECT ur.id_usuario, (SELECT id_rol FROM rol WHERE codigo = 'SOLICITANTE'), 'Migración V2: ex Usuario Básico'
  FROM usuario_rol ur INNER JOIN rol r ON r.id_rol = ur.id_rol
 WHERE r.codigo = 'LECTOR_DOCUMENTOS';

INSERT INTO usuario_rol (id_usuario, id_rol, motivo)
SELECT ur.id_usuario, (SELECT id_rol FROM rol WHERE codigo = 'GESTOR_DOCUMENTOS'), 'Migración V2: ex Administrador (gestión de documentos)'
  FROM usuario_rol ur INNER JOIN rol r ON r.id_rol = ur.id_rol
 WHERE r.codigo = 'ADMIN_GENERAL';

-- Categorías de documentos: ENUM -> VARCHAR (agregar servicios sin alterar el esquema)
ALTER TABLE categoria
    MODIFY nombre_categoria VARCHAR(150) NOT NULL,
    ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1,
    ADD CONSTRAINT uq_categoria_nombre UNIQUE (nombre_categoria);

-- Parámetros configurables sin tocar código
CREATE TABLE configuracion (
    clave                VARCHAR(80)  NOT NULL PRIMARY KEY,
    valor                VARCHAR(255) NOT NULL,
    tipo                 ENUM('entero','booleano','texto') NOT NULL DEFAULT 'texto',
    descripcion          VARCHAR(255) NULL,
    actualizado_por      INT          NULL,
    fecha_actualizacion  DATETIME     NULL,
    CONSTRAINT fk_config_usuario FOREIGN KEY (actualizado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Auditoría de solo inserción (el usuario de la aplicación solo tiene SELECT/INSERT sobre esta tabla)
CREATE TABLE auditoria (
    id_auditoria  BIGINT AUTO_INCREMENT PRIMARY KEY,
    fecha_hora    DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    id_usuario    INT          NULL,
    accion        VARCHAR(80)  NOT NULL,
    entidad       VARCHAR(60)  NULL,
    id_entidad    VARCHAR(40)  NULL,
    antes         JSON         NULL,
    despues       JSON         NULL,
    motivo        VARCHAR(500) NULL,
    resultado     ENUM('ok','denegado','error') NOT NULL DEFAULT 'ok',
    ip            VARCHAR(45)  NULL,
    user_agent    VARCHAR(255) NULL,
    INDEX idx_aud_entidad (entidad, id_entidad, fecha_hora),
    INDEX idx_aud_usuario (id_usuario, fecha_hora),
    INDEX idx_aud_accion (accion, fecha_hora)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
