-- =====================================================================
-- 0005 — Catálogo de módulos y permisos, permisos de cada rol y configuración inicial.
-- Todos los valores se pueden modificar luego desde Administración.
-- =====================================================================

INSERT INTO modulo (codigo, nombre, orden) VALUES
    ('traslados',  'Traslados',      1),
    ('flota',      'Flota',          2),
    ('documentos', 'Documentación',  3),
    ('encuestas',  'Encuestas',      4),
    ('admin',      'Administración', 5);

INSERT INTO permiso (codigo, id_modulo, nombre, descripcion, admite_alcance)
SELECT v.codigo, m.id_modulo, v.nombre, v.descr, v.alc FROM (
              SELECT 'traslados.solicitud.crear' AS codigo, 'traslados' AS modulo, 'Crear solicitudes de traslado' AS nombre, 'Registrar nuevas solicitudes.' AS descr, 0 AS alc
    UNION ALL SELECT 'traslados.solicitud.ver', 'traslados', 'Ver solicitudes', 'Consultar solicitudes según el alcance (propias, del área o todas).', 1
    UNION ALL SELECT 'traslados.solicitud.cancelar', 'traslados', 'Cancelar solicitudes pendientes', 'Cancelar solicitudes en estado Pendiente.', 1
    UNION ALL SELECT 'traslados.solicitud.aprobar', 'traslados', 'Aprobar o rechazar solicitudes', 'Resolver solicitudes pendientes (nunca las propias).', 1
    UNION ALL SELECT 'traslados.planificacion.gestionar', 'traslados', 'Planificar y asignar traslados', 'Asignar unidad y personal, reprogramar y cancelar traslados.', 1
    UNION ALL SELECT 'traslados.ejecucion.operar', 'traslados', 'Operar traslados', 'Iniciar, finalizar y registrar entregas de traslados.', 1
    UNION ALL SELECT 'traslados.historial.ver', 'traslados', 'Ver historial de traslados', 'Consultar el historial y la trazabilidad.', 1
    UNION ALL SELECT 'traslados.confidencial.ver', 'traslados', 'Ver detalle confidencial de traslados', 'Acceder al detalle de documentación confidencial (queda auditado).', 1
    UNION ALL SELECT 'flota.vehiculo.ver', 'flota', 'Ver unidades', 'Consultar unidades, estado y agenda.', 0
    UNION ALL SELECT 'flota.vehiculo.gestionar', 'flota', 'Administrar unidades', 'Alta y edición de vehículos, estado operativo y limpieza.', 0
    UNION ALL SELECT 'flota.disponibilidad.gestionar', 'flota', 'Gestionar indisponibilidades', 'Registrar franjas en las que una unidad no puede usarse.', 0
    UNION ALL SELECT 'documentos.documento.ver', 'documentos', 'Ver documentos', 'Consultar el repositorio de documentos no confidenciales.', 0
    UNION ALL SELECT 'documentos.documento.gestionar', 'documentos', 'Gestionar documentos', 'Cargar, editar y suspender documentos no confidenciales.', 0
    UNION ALL SELECT 'documentos.confidencial.ver', 'documentos', 'Ver documentos confidenciales', 'Consultar y descargar documentos confidenciales (queda auditado).', 0
    UNION ALL SELECT 'documentos.confidencial.gestionar', 'documentos', 'Gestionar documentos confidenciales', 'Cargar y editar documentos confidenciales.', 0
    UNION ALL SELECT 'documentos.qr.ver', 'documentos', 'Ver código QR', 'Ver e imprimir el código QR del repositorio público.', 0
    UNION ALL SELECT 'encuestas.estadisticas.ver', 'encuestas', 'Ver estadísticas de encuestas', 'Indicadores y evolución temporal.', 0
    UNION ALL SELECT 'encuestas.comentarios.ver', 'encuestas', 'Ver comentarios de encuestas', 'Leer los comentarios libres de los pacientes.', 0
    UNION ALL SELECT 'encuestas.encuesta.administrar', 'encuestas', 'Administrar encuestas', 'Habilitar encuestas por documento y moderar comentarios.', 0
    UNION ALL SELECT 'admin.usuario.ver', 'admin', 'Ver usuarios', 'Consultar usuarios según el alcance.', 1
    UNION ALL SELECT 'admin.usuario.gestionar', 'admin', 'Gestionar usuarios', 'Alta y edición de usuarios y contraseñas.', 0
    UNION ALL SELECT 'admin.usuario.bloquear', 'admin', 'Bloquear y reactivar usuarios', 'Suspender o reactivar cuentas según el alcance.', 1
    UNION ALL SELECT 'admin.asignacion.gestionar', 'admin', 'Asignar roles', 'Otorgar y revocar roles (con área y vigencia).', 1
    UNION ALL SELECT 'admin.rol.gestionar', 'admin', 'Gestionar roles y permisos', 'Definir qué permisos incluye cada rol.', 0
    UNION ALL SELECT 'admin.catalogo.gestionar', 'admin', 'Gestionar catálogos y configuración', 'Áreas, tipos de traslado, ubicaciones, calendario, módulos y parámetros.', 0
    UNION ALL SELECT 'admin.auditoria.ver', 'admin', 'Ver auditoría', 'Consultar el registro de auditoría.', 0
) v INNER JOIN modulo m ON m.codigo = v.modulo;

INSERT INTO rol_permiso (id_rol, id_permiso, alcance)
SELECT r.id_rol, p.id_permiso, v.alcance FROM (
              SELECT 'SOLICITANTE' AS rol, 'traslados.solicitud.crear' AS permiso, 'global' AS alcance
    UNION ALL SELECT 'SOLICITANTE', 'traslados.solicitud.ver', 'propio'
    UNION ALL SELECT 'SOLICITANTE', 'traslados.solicitud.cancelar', 'propio'

    UNION ALL SELECT 'GESTOR_TRASLADOS', 'traslados.solicitud.ver', 'global'
    UNION ALL SELECT 'GESTOR_TRASLADOS', 'traslados.solicitud.aprobar', 'global'
    UNION ALL SELECT 'GESTOR_TRASLADOS', 'traslados.solicitud.cancelar', 'global'
    UNION ALL SELECT 'GESTOR_TRASLADOS', 'traslados.planificacion.gestionar', 'global'
    UNION ALL SELECT 'GESTOR_TRASLADOS', 'traslados.historial.ver', 'global'
    UNION ALL SELECT 'GESTOR_TRASLADOS', 'flota.vehiculo.ver', 'global'

    UNION ALL SELECT 'GESTOR_FLOTA', 'flota.vehiculo.ver', 'global'
    UNION ALL SELECT 'GESTOR_FLOTA', 'flota.vehiculo.gestionar', 'global'
    UNION ALL SELECT 'GESTOR_FLOTA', 'flota.disponibilidad.gestionar', 'global'

    UNION ALL SELECT 'PERSONAL_TRASLADO', 'traslados.ejecucion.operar', 'propio'
    UNION ALL SELECT 'PERSONAL_TRASLADO', 'traslados.solicitud.ver', 'propio'
    UNION ALL SELECT 'PERSONAL_TRASLADO', 'flota.vehiculo.ver', 'global'

    UNION ALL SELECT 'VISOR_CONFIDENCIAL', 'traslados.confidencial.ver', 'global'
    UNION ALL SELECT 'VISOR_CONFIDENCIAL', 'documentos.confidencial.ver', 'global'

    UNION ALL SELECT 'GESTOR_DOCUMENTOS', 'documentos.documento.ver', 'global'
    UNION ALL SELECT 'GESTOR_DOCUMENTOS', 'documentos.documento.gestionar', 'global'
    UNION ALL SELECT 'GESTOR_DOCUMENTOS', 'documentos.qr.ver', 'global'

    UNION ALL SELECT 'LECTOR_DOCUMENTOS', 'documentos.documento.ver', 'global'
    UNION ALL SELECT 'LECTOR_DOCUMENTOS', 'documentos.qr.ver', 'global'

    UNION ALL SELECT 'ANALISTA_ENCUESTAS', 'encuestas.estadisticas.ver', 'global'
    UNION ALL SELECT 'ANALISTA_ENCUESTAS', 'encuestas.comentarios.ver', 'global'

    UNION ALL SELECT 'ADMIN_ENCUESTAS', 'encuestas.estadisticas.ver', 'global'
    UNION ALL SELECT 'ADMIN_ENCUESTAS', 'encuestas.comentarios.ver', 'global'
    UNION ALL SELECT 'ADMIN_ENCUESTAS', 'encuestas.encuesta.administrar', 'global'

    UNION ALL SELECT 'GESTOR_USUARIOS_AREA', 'admin.usuario.ver', 'area'
    UNION ALL SELECT 'GESTOR_USUARIOS_AREA', 'admin.usuario.bloquear', 'area'

    UNION ALL SELECT 'ADMIN_GENERAL', 'admin.usuario.ver', 'global'
    UNION ALL SELECT 'ADMIN_GENERAL', 'admin.usuario.gestionar', 'global'
    UNION ALL SELECT 'ADMIN_GENERAL', 'admin.usuario.bloquear', 'global'
    UNION ALL SELECT 'ADMIN_GENERAL', 'admin.asignacion.gestionar', 'global'
    UNION ALL SELECT 'ADMIN_GENERAL', 'admin.rol.gestionar', 'global'
    UNION ALL SELECT 'ADMIN_GENERAL', 'admin.catalogo.gestionar', 'global'
    UNION ALL SELECT 'ADMIN_GENERAL', 'admin.auditoria.ver', 'global'
) v
INNER JOIN rol r ON r.codigo = v.rol
INNER JOIN permiso p ON p.codigo = v.permiso;

INSERT INTO configuracion (clave, valor, tipo, descripcion) VALUES
    ('traslados.duracion_estimada_min', '90', 'entero',   'Duración estimada por defecto de un traslado (minutos) para reservar la unidad.'),
    ('traslados.exigir_acompanante',    '1',  'booleano', 'Si es 1, no se puede asignar un traslado sin acompañante ("el chofer nunca va solo"). Pendiente de validación.'),
    ('encuestas.umbral_minimo',         '5',  'entero',   'Mínimo de respuestas para mostrar un desglose (protege el anonimato).'),
    ('seguridad.sesion_inactividad_min','30', 'entero',   'Minutos de inactividad tras los que se cierra la sesión.'),
    ('seguridad.login_max_intentos',    '5',  'entero',   'Intentos fallidos de inicio de sesión antes del bloqueo temporal.'),
    ('seguridad.login_bloqueo_min',     '15', 'entero',   'Minutos de bloqueo temporal tras superar los intentos.'),
    ('seguridad.contrasena_min',        '10', 'entero',   'Largo mínimo de contraseña para altas y cambios.');

-- Los usuarios existentes deberán volver a cargar permisos (sesiones abiertas)
UPDATE usuario SET version_permisos = version_permisos + 1, fecha_alta = COALESCE(fecha_alta, NOW());
