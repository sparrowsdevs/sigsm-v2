-- =====================================================================
-- 0002 — Circuito de solicitudes y aprobación, tipos de traslado, prioridad,
--        fechas especiales, direcciones, confidencialidad y entregas.
-- Separa el estado de la SOLICITUD (aprobación) del estado del TRASLADO (operación).
-- =====================================================================

-- Estados de la solicitud (ciclo de aprobación)
CREATE TABLE estado_solicitud (
    id_estado_solicitud INT AUTO_INCREMENT PRIMARY KEY,
    codigo   VARCHAR(30)  NOT NULL,
    nombre   VARCHAR(60)  NOT NULL,
    es_final TINYINT(1)   NOT NULL DEFAULT 0,
    orden    INT          NOT NULL DEFAULT 0,
    CONSTRAINT uq_estado_solicitud_codigo UNIQUE (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO estado_solicitud (codigo, nombre, es_final, orden) VALUES
    ('PENDIENTE', 'Pendiente', 0, 1),
    ('APROBADA',  'Aprobada',  1, 2),
    ('RECHAZADA', 'Rechazada', 1, 3),
    ('CANCELADA', 'Cancelada', 1, 4);

-- Estados del traslado: el código compara por "codigo" estable; "nombre" es solo la etiqueta visible
ALTER TABLE estado_traslado
    ADD COLUMN codigo   VARCHAR(30) NULL AFTER id_estado,
    ADD COLUMN es_final TINYINT(1)  NOT NULL DEFAULT 0,
    ADD COLUMN orden    INT         NOT NULL DEFAULT 0;

UPDATE estado_traslado SET codigo = 'POR_ASIGNAR', nombre = 'Por asignar', orden = 1 WHERE nombre = 'Solicitado';
UPDATE estado_traslado SET codigo = 'ASIGNADO',    nombre = 'Asignado',    orden = 2 WHERE nombre = 'Vehículo Asignado';
UPDATE estado_traslado SET codigo = 'EN_CURSO',    nombre = 'En curso',    orden = 3 WHERE nombre = 'En Tránsito';
UPDATE estado_traslado SET codigo = 'FINALIZADO',  nombre = 'Finalizado',  orden = 4, es_final = 1 WHERE nombre = 'Completado';
UPDATE estado_traslado SET codigo = 'CANCELADO',   nombre = 'Cancelado',   orden = 5, es_final = 1 WHERE nombre = 'Cancelado';
UPDATE estado_traslado SET codigo = CONCAT('ESTADO_', id_estado) WHERE codigo IS NULL;

ALTER TABLE estado_traslado
    MODIFY codigo VARCHAR(30) NOT NULL,
    ADD CONSTRAINT uq_estado_traslado_codigo UNIQUE (codigo);

-- Tipo de traslado: catálogo con banderas de comportamiento (evita condiciones rígidas en el código)
CREATE TABLE tipo_traslado (
    id_tipo_traslado           INT AUTO_INCREMENT PRIMARY KEY,
    codigo                     VARCHAR(40)  NOT NULL,
    nombre                     VARCHAR(100) NOT NULL,
    descripcion                VARCHAR(255) NULL,
    requiere_paciente          TINYINT(1)   NOT NULL DEFAULT 0,
    requiere_equipamiento      TINYINT(1)   NOT NULL DEFAULT 0,
    requiere_descripcion_carga TINYINT(1)   NOT NULL DEFAULT 0,
    admite_confidencial        TINYINT(1)   NOT NULL DEFAULT 0,
    activo                     TINYINT(1)   NOT NULL DEFAULT 1,
    orden                      INT          NOT NULL DEFAULT 0,
    CONSTRAINT uq_tipo_traslado_codigo UNIQUE (codigo),
    CONSTRAINT uq_tipo_traslado_nombre UNIQUE (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo INICIAL configurable (pendiente de validación del Hospital; se edita desde Administración)
INSERT INTO tipo_traslado (codigo, nombre, descripcion, requiere_paciente, requiere_equipamiento, requiere_descripcion_carga, admite_confidencial, orden) VALUES
    ('PACIENTE',              'Paciente',                       'Traslado de un paciente.',                                   1, 1, 0, 0, 1),
    ('MATERIAL_BIOLOGICO',    'Material biológico',             'Muestras u otro material biológico.',                        0, 0, 1, 0, 2),
    ('MEDICAMENTOS',          'Medicamentos',                   'Medicación e insumos farmacéuticos.',                        0, 0, 1, 0, 3),
    ('DOCUMENTACION',         'Documentación',                  'Documentación entre establecimientos (puede ser confidencial).', 0, 0, 1, 1, 4),
    ('PERSONAL',              'Personal del Hospital',          'Traslado de funcionarios del Hospital de Clínicas.',         0, 0, 1, 0, 5),
    ('EQUIPAMIENTO',          'Equipamiento y materiales',      'Equipos, materiales no biológicos u otros elementos.',       0, 0, 1, 0, 6),
    ('OTRO',                  'Otros elementos o servicios',    'Casos no contemplados en las categorías anteriores.',        0, 0, 1, 1, 7);

-- Prioridad (semáforo). Catálogo INICIAL configurable; los criterios clínicos los define el Hospital.
CREATE TABLE prioridad (
    id_prioridad INT AUTO_INCREMENT PRIMARY KEY,
    codigo       VARCHAR(30)  NOT NULL,
    nombre       VARCHAR(60)  NOT NULL,
    nivel        INT          NOT NULL,
    color        ENUM('verde','amarillo','rojo','gris') NOT NULL DEFAULT 'gris',
    activo       TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT uq_prioridad_codigo UNIQUE (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO prioridad (codigo, nombre, nivel, color) VALUES
    ('NORMAL',     'Normal',     1, 'verde'),
    ('PREFERENTE', 'Preferente', 2, 'amarillo'),
    ('ALTA',       'Alta',       3, 'rojo');

-- Calendario institucional: fechas especiales (NO es una urgencia médica)
CREATE TABLE calendario_especial (
    id_fecha_especial  INT AUTO_INCREMENT PRIMARY KEY,
    nombre             VARCHAR(120) NOT NULL,
    fecha              DATE         NULL,          -- fecha puntual (p. ej. Carnaval de un año dado)
    mes                TINYINT      NULL,          -- fecha recurrente anual (mes/día)
    dia                TINYINT      NULL,
    tipo               ENUM('feriado','institucional','otro') NOT NULL DEFAULT 'institucional',
    nivel_alerta       ENUM('informativa','importante') NOT NULL DEFAULT 'importante',
    anticipacion_dias  INT          NOT NULL DEFAULT 0,
    observaciones      VARCHAR(255) NULL,
    activo             TINYINT(1)   NOT NULL DEFAULT 1,
    creado_por         INT          NULL,
    CONSTRAINT chk_cal_fecha CHECK ((fecha IS NOT NULL AND mes IS NULL AND dia IS NULL)
                                 OR (fecha IS NULL AND mes BETWEEN 1 AND 12 AND dia BETWEEN 1 AND 31)),
    CONSTRAINT fk_cal_usuario FOREIGN KEY (creado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_cal_fecha (fecha),
    INDEX idx_cal_mes_dia (mes, dia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fechas iniciales sugeridas (editables desde Administración)
INSERT INTO calendario_especial (nombre, mes, dia, tipo, nivel_alerta, anticipacion_dias) VALUES
    ('Año Nuevo',                          1,  1, 'feriado',       'importante', 7),
    ('Día de los Trabajadores',            5,  1, 'feriado',       'importante', 7),
    ('Jura de la Constitución',            7, 18, 'feriado',       'importante', 7),
    ('Declaratoria de la Independencia',   8, 25, 'feriado',       'importante', 7),
    ('Navidad',                           12, 25, 'feriado',       'importante', 7),
    ('Fin de año',                        12, 31, 'institucional', 'importante', 7);

-- Ubicaciones: lugares institucionales con dirección estructurada. Las direcciones
-- particulares (p. ej. domicilios) se registran como ubicaciones NO institucionales,
-- ligadas a la solicitud y nunca listadas en el catálogo general.
ALTER TABLE ubicacion
    ADD COLUMN es_institucional TINYINT(1)   NOT NULL DEFAULT 1,
    ADD COLUMN calle            VARCHAR(150) NULL,
    ADD COLUMN numero_puerta    VARCHAR(20)  NULL,
    ADD COLUMN esquina          VARCHAR(150) NULL,
    ADD COLUMN localidad        VARCHAR(100) NULL,
    ADD COLUMN referencia       VARCHAR(255) NULL,
    ADD COLUMN activo           TINYINT(1)   NOT NULL DEFAULT 1,
    ADD COLUMN creado_por       INT          NULL,
    ADD CONSTRAINT fk_ubicacion_usuario FOREIGN KEY (creado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD INDEX idx_ubicacion_inst (es_institucional, activo);

-- Solicitud: datos del pedido, aprobación y marcas (fecha especial, confidencial)
ALTER TABLE solicitud_traslado
    MODIFY ci_paciente      VARCHAR(20) NULL,
    MODIFY id_tipo_elemento INT         NULL,
    MODIFY estado_solicitud VARCHAR(50) NULL COMMENT 'OBSOLETO (V1). Usar id_estado_solicitud.',
    ADD COLUMN fecha_creacion          DATETIME     NULL,
    ADD COLUMN id_tipo_traslado        INT          NULL,
    ADD COLUMN id_area_solicitante     INT          NULL,
    ADD COLUMN id_prioridad            INT          NULL,
    ADD COLUMN fecha_hora_solicitada   DATETIME     NULL,
    ADD COLUMN con_retorno             TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN detalle_carga           VARCHAR(500) NULL,
    ADD COLUMN observaciones           VARCHAR(1000) NULL,
    ADD COLUMN contiene_confidencial   TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN id_fecha_especial       INT          NULL,
    ADD COLUMN nombre_fecha_especial   VARCHAR(120) NULL COMMENT 'Copia al momento de crear (no cambia si se edita el calendario)',
    ADD COLUMN id_estado_solicitud     INT          NULL,
    ADD COLUMN id_usuario_resuelve     INT          NULL,
    ADD COLUMN fecha_resolucion        DATETIME     NULL,
    ADD COLUMN observacion_resolucion  VARCHAR(1000) NULL,
    ADD COLUMN origen_legacy           TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = registrada en V1, sin circuito de aprobación',
    ADD CONSTRAINT fk_sol_tipo FOREIGN KEY (id_tipo_traslado) REFERENCES tipo_traslado(id_tipo_traslado) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_sol_area FOREIGN KEY (id_area_solicitante) REFERENCES area(id_area) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_sol_prioridad FOREIGN KEY (id_prioridad) REFERENCES prioridad(id_prioridad) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_sol_fecha_esp FOREIGN KEY (id_fecha_especial) REFERENCES calendario_especial(id_fecha_especial) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_sol_estado FOREIGN KEY (id_estado_solicitud) REFERENCES estado_solicitud(id_estado_solicitud) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_sol_resuelve FOREIGN KEY (id_usuario_resuelve) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE;

-- Traslado: estado operativo actual, franja estimada (necesaria para evitar conflictos de agenda)
ALTER TABLE traslado
    ADD COLUMN id_estado_actual      INT          NULL,
    ADD COLUMN hora_fin_estimada     DATETIME     NULL,
    ADD COLUMN observaciones         VARCHAR(1000) NULL,
    ADD CONSTRAINT fk_traslado_estado FOREIGN KEY (id_estado_actual) REFERENCES estado_traslado(id_estado) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT uq_traslado_solicitud UNIQUE (id_solicitud);

-- Historial: también registra la etapa de la solicitud, el estado anterior y la observación.
-- Se elimina el ON DELETE CASCADE que podía destruir la trazabilidad.
ALTER TABLE historial_estado DROP FOREIGN KEY historial_estado_ibfk_1;
ALTER TABLE historial_estado
    MODIFY id_traslado INT NULL,
    MODIFY id_estado   INT NULL,
    ADD COLUMN id_solicitud         INT          NULL AFTER id_historial,
    ADD COLUMN id_estado_solicitud  INT          NULL,
    ADD COLUMN estado_anterior      VARCHAR(60)  NULL,
    ADD COLUMN observacion          VARCHAR(1000) NULL,
    ADD CONSTRAINT fk_hist_traslado FOREIGN KEY (id_traslado) REFERENCES traslado(id_traslado) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_hist_solicitud FOREIGN KEY (id_solicitud) REFERENCES solicitud_traslado(id_solicitud) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_hist_estado_sol FOREIGN KEY (id_estado_solicitud) REFERENCES estado_solicitud(id_estado_solicitud) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD INDEX idx_hist_solicitud (id_solicitud, id_historial);

-- Detalle restringido de documentación confidencial (tabla aparte: los listados no la consultan)
CREATE TABLE solicitud_confidencial (
    id_solicitud           INT          NOT NULL PRIMARY KEY,
    descripcion_restringida VARCHAR(1000) NOT NULL,
    cantidad_bultos        INT          NULL,
    identificador_precinto VARCHAR(80)  NULL,
    destinatario_nombre    VARCHAR(150) NULL,
    destinatario_cargo     VARCHAR(150) NULL,
    CONSTRAINT fk_conf_solicitud FOREIGN KEY (id_solicitud) REFERENCES solicitud_traslado(id_solicitud) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_conf_bultos CHECK (cantidad_bultos IS NULL OR cantidad_bultos > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de entrega (trazabilidad: quién recibió, cuándo y en qué condiciones)
CREATE TABLE entrega (
    id_entrega              INT AUTO_INCREMENT PRIMARY KEY,
    id_solicitud            INT          NOT NULL,
    id_traslado             INT          NULL,
    entregado_por           INT          NOT NULL,
    recibido_por_nombre     VARCHAR(150) NOT NULL,
    recibido_por_documento  VARCHAR(20)  NULL,
    recibido_por_cargo      VARCHAR(150) NULL,
    fecha_hora              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    conforme                TINYINT(1)   NOT NULL DEFAULT 1,
    precinto_intacto        TINYINT(1)   NULL,
    observacion             VARCHAR(500) NULL,
    CONSTRAINT fk_entrega_solicitud FOREIGN KEY (id_solicitud) REFERENCES solicitud_traslado(id_solicitud) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_entrega_traslado FOREIGN KEY (id_traslado) REFERENCES traslado(id_traslado) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_entrega_usuario FOREIGN KEY (entregado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_entrega_solicitud (id_solicitud)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Registros históricos (V1): NO se inventan aprobaciones.
-- Se marcan como origen_legacy = 1 y estado de solicitud "Aprobada" solo para
-- que el traslado operativo siga visible; el historial no registra ningún aprobador.
-- ---------------------------------------------------------------------
UPDATE historial_estado h INNER JOIN traslado t ON t.id_traslado = h.id_traslado
   SET h.id_solicitud = t.id_solicitud;

UPDATE solicitud_traslado s
   SET s.origen_legacy = 1,
       s.id_estado_solicitud = (SELECT id_estado_solicitud FROM estado_solicitud WHERE codigo = 'APROBADA'),
       s.id_tipo_traslado = (SELECT id_tipo_traslado FROM tipo_traslado WHERE codigo = 'PACIENTE'),
       s.id_prioridad = (SELECT id_prioridad FROM prioridad WHERE codigo = 'NORMAL');

UPDATE solicitud_traslado s
   SET s.fecha_creacion = (SELECT MIN(h.fecha_hora) FROM historial_estado h WHERE h.id_solicitud = s.id_solicitud),
       s.fecha_hora_solicitada = (SELECT t.hora_prevista FROM traslado t WHERE t.id_solicitud = s.id_solicitud LIMIT 1);

UPDATE solicitud_traslado SET fecha_creacion = COALESCE(fecha_creacion, fecha_hora_solicitada, NOW());

UPDATE traslado t
   SET t.id_estado_actual = (SELECT h.id_estado FROM historial_estado h
                              WHERE h.id_traslado = t.id_traslado AND h.id_estado IS NOT NULL
                              ORDER BY h.id_historial DESC LIMIT 1),
       t.hora_fin_estimada = DATE_ADD(t.hora_prevista, INTERVAL 90 MINUTE);

UPDATE traslado SET id_estado_actual = (SELECT id_estado FROM estado_traslado WHERE codigo = 'POR_ASIGNAR')
 WHERE id_estado_actual IS NULL;

ALTER TABLE solicitud_traslado
    MODIFY fecha_creacion      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    MODIFY id_tipo_traslado    INT NOT NULL,
    MODIFY id_prioridad        INT NOT NULL,
    MODIFY id_estado_solicitud INT NOT NULL,
    ADD INDEX idx_sol_estado_fecha (id_estado_solicitud, fecha_creacion),
    ADD INDEX idx_sol_solicitante (id_usuario_solicita, fecha_creacion),
    ADD INDEX idx_sol_area (id_area_solicitante, id_estado_solicitud);

ALTER TABLE traslado
    MODIFY id_estado_actual INT NOT NULL,
    ADD INDEX idx_traslado_agenda (id_estado_actual, hora_prevista);

-- Las solicitudes nuevas pueden no tener traslado aún: id_solicitud pasa a ser obligatorio en el historial
ALTER TABLE historial_estado MODIFY id_solicitud INT NOT NULL;
