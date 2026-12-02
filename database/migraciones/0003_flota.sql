-- =====================================================================
-- 0003 — Gestión de flota: estado operativo, limpieza, indisponibilidades,
--        reservas por franja horaria e historial de cambios.
-- "Reservado" NO se guarda como estado: se deriva de una reserva activa.
-- =====================================================================

CREATE TABLE vehiculo_estado_operativo (
    id_estado_operativo INT AUTO_INCREMENT PRIMARY KEY,
    codigo              VARCHAR(30) NOT NULL,
    nombre              VARCHAR(60) NOT NULL,
    permite_asignacion  TINYINT(1)  NOT NULL DEFAULT 0,
    orden               INT         NOT NULL DEFAULT 0,
    CONSTRAINT uq_veo_codigo UNIQUE (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO vehiculo_estado_operativo (codigo, nombre, permite_asignacion, orden) VALUES
    ('DISPONIBLE',         'Disponible',            1, 1),
    ('NO_DISPONIBLE',      'No disponible',         0, 2),
    ('MANTENIMIENTO',      'En mantenimiento',      0, 3),
    ('FUERA_SERVICIO',     'Fuera de servicio',     0, 4),
    ('PENDIENTE_REVISION', 'Pendiente de revisión', 0, 5);

ALTER TABLE vehiculo
    ADD COLUMN identificador_interno VARCHAR(30)  NULL AFTER id_vehiculo,
    ADD COLUMN id_estado_operativo   INT          NULL,
    ADD COLUMN estado_limpieza       ENUM('limpio','pendiente','en_desinfeccion') NOT NULL DEFAULT 'limpio',
    ADD COLUMN observaciones         VARCHAR(500) NULL,
    ADD COLUMN activo                TINYINT(1)   NOT NULL DEFAULT 1,
    ADD COLUMN fecha_actualizacion   DATETIME     NULL,
    ADD COLUMN actualizado_por       INT          NULL,
    ADD CONSTRAINT fk_vehiculo_estado FOREIGN KEY (id_estado_operativo) REFERENCES vehiculo_estado_operativo(id_estado_operativo) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT fk_vehiculo_usuario FOREIGN KEY (actualizado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE;

UPDATE vehiculo SET id_estado_operativo = (SELECT id_estado_operativo FROM vehiculo_estado_operativo WHERE codigo = 'DISPONIBLE');

ALTER TABLE vehiculo
    MODIFY id_estado_operativo INT NOT NULL,
    ADD CONSTRAINT uq_vehiculo_matricula UNIQUE (matricula),
    ADD CONSTRAINT uq_vehiculo_identificador UNIQUE (identificador_interno);

-- Franjas en las que una unidad NO puede usarse (mantenimiento, "disponible hasta las 14:00", etc.)
CREATE TABLE vehiculo_indisponibilidad (
    id_indisponibilidad INT AUTO_INCREMENT PRIMARY KEY,
    id_vehiculo         INT          NOT NULL,
    inicio              DATETIME     NOT NULL,
    fin                 DATETIME     NOT NULL,
    motivo              ENUM('mantenimiento','limpieza','fuera_de_horario','otro') NOT NULL DEFAULT 'otro',
    observacion         VARCHAR(255) NULL,
    activa              TINYINT(1)   NOT NULL DEFAULT 1,
    registrado_por      INT          NOT NULL,
    fecha_registro      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_indisp_franja CHECK (fin > inicio),
    CONSTRAINT fk_indisp_vehiculo FOREIGN KEY (id_vehiculo) REFERENCES vehiculo(id_vehiculo) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_indisp_usuario FOREIGN KEY (registrado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_indisp_franja (id_vehiculo, activa, inicio, fin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reserva de una unidad para un traslado en una franja (evita doble asignación)
CREATE TABLE reserva_vehiculo (
    id_reserva   INT AUTO_INCREMENT PRIMARY KEY,
    id_vehiculo  INT      NOT NULL,
    id_traslado  INT      NOT NULL,
    inicio       DATETIME NOT NULL,
    fin          DATETIME NOT NULL,
    estado       ENUM('activa','liberada','cumplida') NOT NULL DEFAULT 'activa',
    creado_por   INT      NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    liberado_por INT      NULL,
    fecha_liberacion DATETIME NULL,
    CONSTRAINT chk_reserva_franja CHECK (fin > inicio),
    CONSTRAINT fk_reserva_vehiculo FOREIGN KEY (id_vehiculo) REFERENCES vehiculo(id_vehiculo) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reserva_traslado FOREIGN KEY (id_traslado) REFERENCES traslado(id_traslado) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reserva_creador FOREIGN KEY (creado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_reserva_libera FOREIGN KEY (liberado_por) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_reserva_agenda (id_vehiculo, estado, inicio, fin),
    INDEX idx_reserva_traslado (id_traslado, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial funcional de cada unidad (se muestra en el panel de flota)
CREATE TABLE vehiculo_historial (
    id_historial_vehiculo INT AUTO_INCREMENT PRIMARY KEY,
    id_vehiculo    INT          NOT NULL,
    campo          VARCHAR(60)  NOT NULL,
    valor_anterior VARCHAR(255) NULL,
    valor_nuevo    VARCHAR(255) NULL,
    observacion    VARCHAR(500) NULL,
    id_usuario     INT          NOT NULL,
    fecha_hora     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_vh_vehiculo FOREIGN KEY (id_vehiculo) REFERENCES vehiculo(id_vehiculo) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_vh_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_vh_vehiculo (id_vehiculo, fecha_hora)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Traslados V1 activos con vehículo: se crea la reserva equivalente para que la agenda sea coherente
INSERT INTO reserva_vehiculo (id_vehiculo, id_traslado, inicio, fin, estado)
SELECT t.id_vehiculo, t.id_traslado, t.hora_prevista, t.hora_fin_estimada, 'activa'
  FROM traslado t INNER JOIN estado_traslado e ON e.id_estado = t.id_estado_actual
 WHERE t.id_vehiculo IS NOT NULL AND e.codigo IN ('ASIGNADO','EN_CURSO')
   AND t.hora_prevista IS NOT NULL AND t.hora_fin_estimada > t.hora_prevista;
