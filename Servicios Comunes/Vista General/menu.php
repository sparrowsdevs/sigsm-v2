<?php
/*
 * Definición DECLARATIVA del menú. Cada ítem declara el/los permisos que exige
 * (alcanza con uno). Es la misma regla que aplican las vistas en el servidor,
 * por lo que nunca se muestra un enlace que luego responda "sin permiso".
 */
declare(strict_types=1);

const RAIZ = '';

function sigsmMenu(): array
{
    $amb = '/Modulo%20Ambulancias/Vista/';
    $flota = '/Modulo%20Flota/Vista/';
    $doc = '/Modulo%20Documentacion/Vista/';
    $enc = '/Modulo%20Encuestas/Vista/';
    $adm = '/Modulo%20Administracion/Vista/';

    return [
        ['titulo' => null, 'items' => [
            ['id' => 'inicio', 'texto' => 'Inicio', 'icono' => 'dashboard', 'url' => '/Servicios%20Comunes/Vista%20General/inicio.php', 'permisos' => null],
        ]],
        ['titulo' => 'Traslados', 'items' => [
            ['id' => 'mis-solicitudes', 'texto' => 'Mis solicitudes', 'icono' => 'assignment_ind', 'url' => $amb . 'mis-solicitudes.php', 'permisos' => ['traslados.solicitud.crear']],
            ['id' => 'nueva-solicitud', 'texto' => 'Nueva solicitud', 'icono' => 'edit_note', 'url' => $amb . 'form-traslado.php', 'permisos' => ['traslados.solicitud.crear']],
            ['id' => 'bandeja', 'texto' => 'Bandeja de aprobación', 'icono' => 'fact_check', 'url' => $amb . 'bandeja-aprobacion.php', 'permisos' => ['traslados.solicitud.aprobar'], 'contador' => 'pendientes'],
            ['id' => 'planificacion', 'texto' => 'Planificación', 'icono' => 'local_shipping', 'url' => $amb . 'planificacion.php', 'permisos' => ['traslados.planificacion.gestionar', 'traslados.ejecucion.operar']],
            ['id' => 'historial', 'texto' => 'Historial', 'icono' => 'history', 'url' => $amb . 'historial-traslados.php', 'permisos' => ['traslados.historial.ver']],
        ]],
        ['titulo' => 'Flota', 'items' => [
            ['id' => 'flota', 'texto' => 'Gestión de flota', 'icono' => 'airport_shuttle', 'url' => $flota . 'flota.php', 'permisos' => ['flota.vehiculo.ver']],
            ['id' => 'vehiculos', 'texto' => 'Administración de vehículos', 'icono' => 'directions_car', 'url' => $flota . 'vehiculos.php', 'permisos' => ['flota.vehiculo.gestionar']],
        ]],
        ['titulo' => 'Documentación', 'items' => [
            ['id' => 'documentacion', 'texto' => 'Documentación', 'icono' => 'folder_shared', 'url' => $doc . 'panel-documentacion.php', 'permisos' => ['documentos.documento.ver']],
            ['id' => 'cargar-documento', 'texto' => 'Carga de archivos', 'icono' => 'upload_file', 'url' => $doc . 'cargar-documento.php', 'permisos' => ['documentos.documento.gestionar', 'documentos.confidencial.gestionar']],
            ['id' => 'confidencial', 'texto' => 'Documentación confidencial', 'icono' => 'lock', 'url' => $doc . 'documentacion-confidencial.php', 'permisos' => ['documentos.confidencial.ver', 'documentos.confidencial.gestionar']],
        ]],
        ['titulo' => 'Encuestas', 'items' => [
            ['id' => 'encuestas', 'texto' => 'Encuestas', 'icono' => 'rate_review', 'url' => $enc . 'gestion-encuestas.php', 'permisos' => ['encuestas.encuesta.administrar', 'encuestas.comentarios.ver']],
            ['id' => 'encuestas-resultados', 'texto' => 'Estadísticas', 'icono' => 'analytics', 'url' => $enc . 'resultados-encuestas.php', 'permisos' => ['encuestas.estadisticas.ver']],
        ]],
        ['titulo' => 'Administración', 'items' => [
            ['id' => 'usuarios', 'texto' => 'Usuarios y roles', 'icono' => 'group', 'url' => $adm . 'usuarios.php', 'permisos' => ['admin.usuario.ver']],
            ['id' => 'roles', 'texto' => 'Roles y permisos', 'icono' => 'admin_panel_settings', 'url' => $adm . 'roles.php', 'permisos' => ['admin.rol.gestionar', 'admin.asignacion.gestionar']],
            ['id' => 'catalogos', 'texto' => 'Catálogos y configuración', 'icono' => 'tune', 'url' => $adm . 'catalogos.php', 'permisos' => ['admin.catalogo.gestionar']],
            ['id' => 'auditoria', 'texto' => 'Auditoría', 'icono' => 'policy', 'url' => $adm . 'auditoria.php', 'permisos' => ['admin.auditoria.ver']],
        ]],
    ];
}
