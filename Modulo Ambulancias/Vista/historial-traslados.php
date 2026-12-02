<?php
/*
 * Historial de solicitudes y traslados (según el alcance de traslados.historial.ver),
 * con filtros y exportación CSV (sin datos personales; la exportación queda auditada).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/SolicitudModelo.php';
require_once __DIR__ . '/parciales.php';

$auth = new AuthController();
$auth->protegerVista('traslados.historial.ver');
$paginaActual = 'historial';
$tituloPagina = 'Historial de traslados';

$modelo = new SolicitudModelo();
$estados = array_column($modelo->estadosSolicitud(), 'nombre', 'codigo');
$tipos = $modelo->tiposTraslado(false);
// Fechas: desde el inicio del sistema hasta un año adelante (hay solicitudes programadas a futuro); validadas en servidor
[$fDesde, $fHasta] = Fechas::rangoConsulta(is_string($_GET['desde'] ?? null) ? $_GET['desde'] : null, is_string($_GET['hasta'] ?? null) ? $_GET['hasta'] : null,
    Fechas::hoy()->modify('-30 days'), true);
$f = [
    'desde' => $fDesde,
    'hasta' => $fHasta,
    'estado' => isset($estados[$_GET['estado'] ?? '']) ? $_GET['estado'] : '',
    'tipo' => in_array($_GET['tipo'] ?? '', array_column($tipos, 'codigo'), true) ? $_GET['tipo'] : '',
    'texto' => mb_substr(trim((string) ($_GET['texto'] ?? '')), 0, 60),
];
$p = [];
$cond = Autorizacion::condicionAlcance('traslados.historial.ver', 's.id_usuario_solicita', 's.id_area_solicitante', $p);
$total = $modelo->contarListado($cond, $p, $f);

if (($_GET['formato'] ?? '') === 'csv') {
    $filas = $modelo->listar($cond, $p, $f, 20000);
    Auditoria::registrar('traslados.historial.exportar', 'solicitud_traslado', null, null, ['filtros' => $f, 'filas' => count($filas), 'total' => $total]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="historial-traslados-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Solicitud', 'Traslado', 'Creada', 'Fecha solicitada', 'Tipo', 'Prioridad', 'Fecha especial', 'Confidencial', 'Origen', 'Destino', 'Área', 'Estado solicitud', 'Estado traslado', 'Resuelta por', 'Unidad'], ';');
    foreach ($filas as $s) {
        fputcsv($out, [
            SolicitudModelo::codigo((int) $s['id_solicitud']), $s['id_traslado'] ? sprintf('TR-%05d', (int) $s['id_traslado']) : '',
            $s['fecha_creacion'], $s['fecha_hora_solicitada'], $s['tipo_nombre'], $s['prioridad_nombre'], $s['nombre_fecha_especial'] ?? '',
            $s['contiene_confidencial'] ? 'Sí' : 'No',
            $s['origen_inst'] ? $s['origen'] : 'Dirección particular', $s['destino_inst'] ? $s['destino'] : 'Dirección particular',
            $s['area_nombre'] ?? '', $s['estado_nombre'], $s['traslado_estado'] ?? '', $s['resuelto_por'] ?? '', $s['matricula'] ?? '',
        ], ';');
    }
    fclose($out);
    exit;
}

$paginacion = Paginacion::desdeUrl($total, 25);
$filas = $modelo->listar($cond, $p, $f, $paginacion->porPagina, $paginacion->offset);

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Historial de traslados</h1>
        <p class="page-subtitle">Solicitudes y traslados con su resolución, estado operativo y responsable.</p>
    </div>
    <div class="acciones-cabecera" id="exportarHistorial">
        <a class="btn btn-outline-sm" href="?<?= esc(http_build_query($f + ['formato' => 'csv'])) ?>"><span class="material-symbols-outlined">download</span> Exportar CSV</a>
    </div>
</div>
<section class="table-section">
    <form class="filtros-linea" method="get" id="filtrosHistorial" data-filtro-vivo="resultadosHistorial exportarHistorial">
        <div class="form-group"><label class="form-label" for="hDesde">Desde (fecha solicitada)</label><input class="form-control" type="date" id="hDesde" name="desde" value="<?= esc($f['desde']) ?>" <?= Fechas::atributos(true) ?>></div>
        <div class="form-group"><label class="form-label" for="hHasta">Hasta</label><input class="form-control" type="date" id="hHasta" name="hasta" value="<?= esc($f['hasta']) ?>" <?= Fechas::atributos(true) ?>></div>
        <div class="form-group"><label class="form-label" for="hEstado">Estado de la solicitud</label>
            <select class="form-control" id="hEstado" name="estado"><option value="">Todos</option>
                <?php foreach ($estados as $c => $n): ?><option value="<?= esc($c) ?>"<?= $f['estado'] === $c ? ' selected' : '' ?>><?= esc($n) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label class="form-label" for="hTipo">Tipo</label>
            <select class="form-control" id="hTipo" name="tipo"><option value="">Todos</option>
                <?php foreach ($tipos as $t): ?><option value="<?= esc($t['codigo']) ?>"<?= $f['tipo'] === $t['codigo'] ? ' selected' : '' ?>><?= esc($t['nombre']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group ancho"><label class="form-label" for="hTexto">Buscar</label><input class="form-control" type="search" autocomplete="off" id="hTexto" name="texto" value="<?= esc($f['texto']) ?>" placeholder="Código, lugar, solicitante o tipo"></div>
        <div class="form-group acciones-filtro"><button class="btn btn-primary solo-sin-js" type="submit">Filtrar</button><a class="btn btn-outline-sm" href="historial-traslados.php" data-limpiar-filtros="filtrosHistorial">Limpiar filtros</a></div>
    </form>
    <div id="resultadosHistorial">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Solicitud</th><th>Tipo</th><th>Origen → destino</th><th>Fecha solicitada</th><th>Solicitante</th><th>Solicitud</th><th>Traslado</th><th style="min-width:150px">Resolvió</th></tr></thead>
            <tbody>
            <?php foreach ($filas as $s): ?>
                <tr>
                    <td class="td-title"><a href="<?= esc(enlaceDetalle((int) $s['id_solicitud'])) ?>"><?= esc(SolicitudModelo::codigo((int) $s['id_solicitud'])) ?></a>
                        <?php if ($s['id_traslado']): ?><p class="td-subtitle"><?= esc(sprintf('TR-%05d', (int) $s['id_traslado'])) ?></p><?php endif; ?></td>
                    <td><?= esc($s['tipo_nombre']) ?><?= chipsSolicitud($s) ?></td>
                    <td><?= esc($s['origen']) ?><br><span class="texto-pequeno">→ <?= esc($s['destino']) ?></span></td>
                    <td><?= esc(fechaCorta($s['fecha_hora_solicitada'])) ?></td>
                    <td><?= esc($s['solicitante']) ?><p class="td-subtitle"><?= esc($s['area_nombre'] ?? 'Sin área') ?></p></td>
                    <td><?= badgeSolicitud($s['estado_codigo'], $s['estado_nombre']) ?></td>
                    <td><?= badgeTraslado($s['traslado_codigo'], $s['traslado_estado']) ?></td>
                    <td><?= $s['resuelto_por'] ? esc($s['resuelto_por']) . '<p class="td-subtitle">' . esc(fechaCorta($s['fecha_resolucion'])) . '</p>' : ($s['origen_legacy'] ? '<span class="texto-pequeno">Sin aprobación (V1)</span>' : '—') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($filas === []): ?><tr><td class="tabla-vacia" colspan="8"><span class="material-symbols-outlined">history</span><p>Sin resultados para los filtros elegidos.</p></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= $paginacion->html('registro(s)', $f) ?>
    </div>
</section>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
