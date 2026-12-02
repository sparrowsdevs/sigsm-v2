<?php
/*
 * Inicio personalizado: una tarjeta por cada área habilitada para el usuario,
 * con indicadores calculados según el ALCANCE de sus permisos.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Autenticacion/AuthController.php';
require_once __DIR__ . '/../../Modulo Ambulancias/Modelo/TrasladoModelo.php';

$auth = new AuthController();
$auth->protegerVista();
$paginaActual = 'inicio';
$tituloPagina = 'Inicio';
$pdo = Conexion::obtenerConexion();
$yo = $auth->idUsuario();
$tarjetas = [];

$sol = new SolicitudModelo();
if (Autorizacion::puede('traslados.solicitud.crear')) {
    $p = [':yo' => $yo];
    $tarjetas[] = [
        'icono' => 'assignment_ind', 'titulo' => 'Mis solicitudes',
        'cifra' => $sol->contar('s.id_usuario_solicita = :yo', $p, SolicitudModelo::PENDIENTE),
        'detalle' => 'pendientes de aprobación · ' . $sol->contar('s.id_usuario_solicita = :yo', $p, SolicitudModelo::APROBADA) . ' aprobadas en total',
        'enlaces' => [['Nueva solicitud', '/Modulo%20Ambulancias/Vista/form-traslado.php', true], ['Ver mis solicitudes', '/Modulo%20Ambulancias/Vista/mis-solicitudes.php', false]],
    ];
}
if (Autorizacion::puede('traslados.solicitud.aprobar')) {
    $p = [];
    $cond = Autorizacion::condicionAlcance('traslados.solicitud.aprobar', 's.id_usuario_solicita', 's.id_area_solicitante', $p) . ' AND s.id_usuario_solicita <> :excl';
    $p[':excl'] = $yo;
    $pend = $sol->contar($cond, $p, SolicitudModelo::PENDIENTE);
    $esp = $sol->contar($cond . ' AND s.nombre_fecha_especial IS NOT NULL', $p, SolicitudModelo::PENDIENTE);
    $tarjetas[] = [
        'icono' => 'fact_check', 'titulo' => 'Bandeja de aprobación', 'cifra' => $pend,
        'detalle' => 'solicitudes esperan su resolución' . ($esp > 0 ? " · $esp en fecha especial" : ''),
        'enlaces' => [['Abrir bandeja', '/Modulo%20Ambulancias/Vista/bandeja-aprobacion.php', true]],
    ];
}
if (Autorizacion::puedeAlguno(['traslados.planificacion.gestionar', 'traslados.ejecucion.operar'])) {
    $tm = new TrasladoModelo();
    $p = [];
    if (Autorizacion::puede('traslados.planificacion.gestionar')) {
        $cond = Autorizacion::condicionAlcance('traslados.planificacion.gestionar', 's.id_usuario_solicita', 's.id_area_solicitante', $p);
        $titulo = 'Planificación de traslados';
    } else {
        $cond = '(t.id_chofer = :yo OR t.id_enfermero = :yo2)';
        $p = [':yo' => $yo, ':yo2' => $yo];
        $titulo = 'Mis traslados asignados';
    }
    $c = $tm->contarPorEstado($cond, $p);
    $tarjetas[] = [
        'icono' => 'local_shipping', 'titulo' => $titulo, 'cifra' => ($c['POR_ASIGNAR'] ?? 0) + ($c['ASIGNADO'] ?? 0),
        'detalle' => ($c['POR_ASIGNAR'] ?? 0) . ' por asignar · ' . ($c['ASIGNADO'] ?? 0) . ' asignados · ' . ($c['EN_CURSO'] ?? 0) . ' en curso',
        'enlaces' => [['Abrir planificación', '/Modulo%20Ambulancias/Vista/planificacion.php', true]],
    ];
}
if (Autorizacion::puede('flota.vehiculo.ver')) {
    $flota = (new FlotaModelo())->listar(false);
    $disp = count(array_filter($flota, static fn ($v) => FlotaModelo::situacion($v)[0] === 'Disponible'));
    $tarjetas[] = [
        'icono' => 'airport_shuttle', 'titulo' => 'Flota', 'cifra' => $disp,
        'detalle' => 'unidades disponibles ahora, de ' . count($flota) . ' activas',
        'enlaces' => [['Gestión de flota', '/Modulo%20Flota/Vista/flota.php', true]],
    ];
}
if (Autorizacion::puede('documentos.documento.ver')) {
    $n = (int) $pdo->query('SELECT COUNT(*) FROM documento WHERE activo = 1 AND confidencial = 0')->fetchColumn();
    $enlaces = [['Ver documentación', '/Modulo%20Documentacion/Vista/panel-documentacion.php', true]];
    if (Autorizacion::puedeAlguno(['documentos.confidencial.ver', 'documentos.confidencial.gestionar'])) {
        $enlaces[] = ['Confidencial', '/Modulo%20Documentacion/Vista/documentacion-confidencial.php', false];
    }
    $tarjetas[] = ['icono' => 'folder_shared', 'titulo' => 'Documentación', 'cifra' => $n, 'detalle' => 'documentos publicados', 'enlaces' => $enlaces];
}
if (Autorizacion::puede('encuestas.estadisticas.ver')) {
    $f = $pdo->query('SELECT COUNT(*) n, AVG(calificacion_acceso) p FROM encuesta_documento WHERE fecha_hora >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)')->fetch();
    $tarjetas[] = [
        'icono' => 'analytics', 'titulo' => 'Encuestas', 'cifra' => (int) $f['n'],
        'detalle' => 'respuestas en los últimos 30 días' . ($f['p'] !== null ? ' · facilidad promedio ' . number_format((float) $f['p'], 1, ',', '.') . '/5' : ''),
        'enlaces' => [['Ver estadísticas', '/Modulo%20Encuestas/Vista/resultados-encuestas.php', true]],
    ];
}
if (Autorizacion::puede('admin.usuario.ver')) {
    $p = [];
    $cond = Autorizacion::condicionAlcance('admin.usuario.ver', 'u.id_usuario', 'u.id_area', $p);
    $c = $pdo->prepare("SELECT SUM(u.activo = 1) act, SUM(u.activo = 0) susp FROM usuario u WHERE $cond");
    $c->execute($p);
    $f = $c->fetch();
    $tarjetas[] = [
        'icono' => 'group', 'titulo' => 'Usuarios', 'cifra' => (int) $f['act'],
        'detalle' => 'activos · ' . (int) $f['susp'] . ' suspendidos' . (Autorizacion::alcance('admin.usuario.ver') === 'area' ? ' (de su área)' : ''),
        'enlaces' => [['Gestionar usuarios', '/Modulo%20Administracion/Vista/usuarios.php', true]],
    ];
}
if (Autorizacion::puede('admin.auditoria.ver')) {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM auditoria WHERE resultado = 'denegado' AND fecha_hora >= DATE_SUB(NOW(), INTERVAL 1 DAY)")->fetchColumn();
    $tarjetas[] = [
        'icono' => 'policy', 'titulo' => 'Auditoría', 'cifra' => $n, 'detalle' => 'accesos denegados o fallidos en las últimas 24 h',
        'enlaces' => [['Ver auditoría', '/Modulo%20Administracion/Vista/auditoria.php', true]],
    ];
}

require __DIR__ . '/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Hola, <?= esc($_SESSION['nombre'] ?? '') ?></h1>
        <p class="page-subtitle">Estas son las áreas del sistema habilitadas para su usuario.</p>
    </div>
</div>

<?php if (!empty($_SESSION['debe_cambiar_contrasena'])): ?>
    <div class="alerta alerta-aviso"><span class="material-symbols-outlined">key</span>
        <span>Su contraseña fue asignada por la administración. <a href="/Servicios%20Comunes/Vista%20General/mi-cuenta.php">Cámbiela ahora</a>.</span></div>
<?php endif; ?>

<?php if ($tarjetas === []): ?>
    <section class="estado-vacio-pagina">
        <span class="material-symbols-outlined">person_off</span>
        <h2 class="card-title">Su usuario todavía no tiene áreas habilitadas</h2>
        <p class="page-subtitle">Solicite a la administración que le asigne los roles correspondientes a su función.</p>
    </section>
<?php else: ?>
    <div class="grid-tarjetas">
        <?php foreach ($tarjetas as $t): ?>
            <section class="tarjeta-modulo">
                <div class="cabecera">
                    <div class="kpi-icon-container bg-blue-light"><span class="material-symbols-outlined"><?= esc($t['icono']) ?></span></div>
                    <h2><?= esc($t['titulo']) ?></h2>
                </div>
                <p class="cifra"><?= (int) $t['cifra'] ?></p>
                <p class="detalle"><?= esc($t['detalle']) ?></p>
                <div class="enlaces">
                    <?php foreach ($t['enlaces'] as [$texto, $url, $principal]): ?>
                        <a class="btn <?= $principal ? 'btn-primary' : 'btn-outline-sm' ?>" href="<?= esc($url) ?>"><?= esc($texto) ?></a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/pie.php'; ?>
