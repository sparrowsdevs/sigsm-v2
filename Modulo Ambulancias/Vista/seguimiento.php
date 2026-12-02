<?php
/*
 * Seguimiento / detalle de una solicitud y su traslado (REEMPLAZA la maqueta de V1:
 * todos los datos salen de la base). Acceso si la solicitud está dentro del alcance
 * de alguno de los permisos de traslados o si el usuario es parte del personal asignado.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/SolicitudModelo.php';
require_once __DIR__ . '/parciales.php';

$auth = new AuthController();
$auth->protegerVista(['traslados.solicitud.ver', 'traslados.solicitud.aprobar', 'traslados.planificacion.gestionar', 'traslados.historial.ver', 'traslados.ejecucion.operar']);
$paginaActual = 'historial';
$tituloPagina = 'Seguimiento de traslado';
$yo = $auth->idUsuario();

$modelo = new SolicitudModelo();
$id = preg_match('/^[1-9]\d{0,9}$/', (string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;
$s = $id > 0 ? $modelo->buscar($id) : false;

$permitido = false;
if ($s !== false) {
    $dueno = (int) $s['id_usuario_solicita'];
    $area = $s['id_area_solicitante'] === null ? null : (int) $s['id_area_solicitante'];
    foreach (['traslados.solicitud.ver', 'traslados.solicitud.aprobar', 'traslados.planificacion.gestionar', 'traslados.historial.ver'] as $perm) {
        if (Autorizacion::dentroDeAlcance($perm, $dueno, $area)) {
            $permitido = true;
            break;
        }
    }
    if (!$permitido && Autorizacion::puede('traslados.ejecucion.operar')) {
        $permitido = Autorizacion::alcance('traslados.ejecucion.operar') === 'global' || (int) $s['id_chofer'] === $yo || (int) $s['id_enfermero'] === $yo;
    }
}
if (!$permitido) {
    if ($s !== false) {
        Auditoria::registrarSeguro('acceso.denegado', 'solicitud_traslado', $id, 'Detalle fuera de alcance');
    }
    http_response_code(404);
    require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
    echo '<section class="estado-vacio-pagina"><span class="material-symbols-outlined">search_off</span><h1 class="page-title">Solicitud no disponible</h1>'
        . '<p class="page-subtitle">La solicitud no existe o no está dentro de su alcance.</p><p><a class="btn btn-primary" href="/Servicios%20Comunes/Vista%20General/inicio.php">Volver al inicio</a></p></section>';
    require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php';
    exit;
}

$verConfidencial = $s['contiene_confidencial'] && Autorizacion::dentroDeAlcance('traslados.confidencial.ver', (int) $s['id_usuario_solicita'], $s['id_area_solicitante'] === null ? null : (int) $s['id_area_solicitante']);
$confidencial = $verConfidencial ? $modelo->detalleConfidencial($id) : false;
$historial = $modelo->historial($id);
// 2.0.6: edición previa a la aprobación (mismas condiciones que aprobar: pendiente, dentro del alcance y no propia)
$puedeModificar = $s['estado_codigo'] === 'PENDIENTE'
    && (int) $s['id_usuario_solicita'] !== $yo
    && Autorizacion::dentroDeAlcance('traslados.solicitud.aprobar', (int) $s['id_usuario_solicita'], $s['id_area_solicitante'] === null ? null : (int) $s['id_area_solicitante']);
$editable = $puedeModificar ? $modelo->datosEditables($id) : false;
$scriptsExtra = ['/Modulo%20Ambulancias/Vista/assets/js/solicitud-edicion.js'];
$entregas = $modelo->entregas($id);
$ids = $modelo->idsUbicaciones($id);
$origen = $modelo->ubicacionCompleta((int) $ids['id_origen']);
$destino = $modelo->ubicacionCompleta((int) $ids['id_destino']);

function direccion(array $u): string
{
    $partes = array_filter([$u['calle'] ? trim($u['calle'] . ' ' . $u['numero_puerta']) : null, $u['esquina'] ? 'esq. ' . $u['esquina'] : null, $u['localidad'], $u['referencia']]);
    return implode(' · ', $partes);
}

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <a class="btn btn-outline-sm" href="javascript:history.back()"><span class="material-symbols-outlined">arrow_back</span> Volver</a>
        <h1 class="page-title" style="margin-top:12px">Seguimiento <?= esc(SolicitudModelo::codigo($id)) ?><?= $s['id_traslado'] ? ' · ' . esc(sprintf('TR-%05d', (int) $s['id_traslado'])) : '' ?></h1>
        <div class="chips"><?= badgeSolicitud($s['estado_codigo'], 'Solicitud: ' . $s['estado_nombre']) ?> <?= $s['traslado_codigo'] ? badgeTraslado($s['traslado_codigo'], 'Traslado: ' . $s['traslado_estado']) : '' ?></div>
        <?= chipsSolicitud($s) ?>
    </div>
</div>

<div class="form-grid">
    <div class="col-main">
        <section class="card">
            <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">description</span></div><h2 class="card-title">Datos de la solicitud</h2></div>
            <dl class="lista-datos">
                <div><dt>Tipo</dt><dd><?= esc($s['tipo_nombre']) ?></dd></div>
                <div><dt>Prioridad</dt><dd><span class="prioridad prioridad-<?= esc($s['prioridad_color']) ?>"><?= esc($s['prioridad_nombre']) ?></span></dd></div>
                <div><dt>Fecha y hora solicitadas</dt><dd><?= esc(fechaCorta($s['fecha_hora_solicitada'])) ?><?= $s['con_retorno'] ? ' · con retorno' : '' ?></dd></div>
                <div><dt>Solicitante</dt><dd><?= esc($s['solicitante']) ?> · <?= esc($s['area_nombre'] ?? 'Sin área') ?></dd></div>
                <?php if ($s['ci_paciente']): ?>
                    <div><dt>Paciente</dt><dd><?= esc($s['paciente_nombre'] . ' ' . $s['paciente_apellido']) ?> · CI <?= esc($s['ci_paciente']) ?></dd></div>
                    <div><dt>Equipamiento</dt><dd><?= esc($s['elemento'] ?? '—') ?></dd></div>
                <?php endif; ?>
                <?php if ($s['detalle_carga']): ?><div><dt>Qué se traslada</dt><dd><?= esc($s['detalle_carga']) ?></dd></div><?php endif; ?>
                <div><dt>Origen</dt><dd><?= esc($origen['es_institucional'] ? $origen['nombre'] : 'Dirección particular') ?><p class="texto-pequeno"><?= esc(direccion($origen)) ?></p></dd></div>
                <div><dt>Destino</dt><dd><?= esc($destino['es_institucional'] ? $destino['nombre'] : 'Dirección particular') ?><p class="texto-pequeno"><?= esc(direccion($destino)) ?></p></dd></div>
                <?php if ($s['observaciones']): ?><div class="span-2"><dt>Observaciones</dt><dd><?= nl2br(esc($s['observaciones'])) ?></dd></div><?php endif; ?>
                <?php if ($s['resuelto_por'] || $s['observacion_resolucion']): ?>
                    <div class="span-2"><dt>Resolución</dt><dd><?= esc($s['estado_nombre']) ?><?= $s['resuelto_por'] ? ' por ' . esc($s['resuelto_por']) . ' el ' . esc(fechaCorta($s['fecha_resolucion'])) : '' ?>
                        <?php if ($s['observacion_resolucion']): ?><p class="texto-pequeno"><?= esc($s['observacion_resolucion']) ?></p><?php endif; ?></dd></div>
                <?php elseif ($s['origen_legacy']): ?>
                    <div class="span-2"><dt>Resolución</dt><dd>Registrada en V1, sin circuito de aprobación (no se registra aprobador).</dd></div>
                <?php endif; ?>
            </dl>
            <?php if ($editable): require __DIR__ . '/parcial-edicion-solicitud.php'; endif; ?>
        </section>

        <?php if ($s['contiene_confidencial']): ?>
            <section class="card">
                <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">lock</span></div><h2 class="card-title">Documentación confidencial</h2></div>
                <?php if ($confidencial): ?>
                    <div class="alerta alerta-aviso"><span class="material-symbols-outlined">visibility</span><span>Su consulta de este detalle quedó registrada en la auditoría.</span></div>
                    <dl class="lista-datos">
                        <div class="span-2"><dt>Detalle restringido</dt><dd><?= nl2br(esc($confidencial['descripcion_restringida'])) ?></dd></div>
                        <div><dt>Bultos / sobres</dt><dd><?= esc($confidencial['cantidad_bultos'] ?? '—') ?></dd></div>
                        <div><dt>Precinto</dt><dd><?= esc($confidencial['identificador_precinto'] ?? '—') ?></dd></div>
                        <div><dt>Destinatario</dt><dd><?= esc(trim(($confidencial['destinatario_nombre'] ?? '') . ' ' . ($confidencial['destinatario_cargo'] ? '(' . $confidencial['destinatario_cargo'] . ')' : '')) ?: '—') ?></dd></div>
                    </dl>
                <?php else: ?>
                    <p class="page-subtitle">Este traslado incluye documentación confidencial. El detalle solo es visible para usuarios con el permiso correspondiente.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($s['id_traslado']): ?>
            <section class="card">
                <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">local_shipping</span></div><h2 class="card-title">Operación del traslado</h2></div>
                <dl class="lista-datos">
                    <div><dt>Franja planificada</dt><dd><?= esc(fechaCorta($s['hora_prevista'])) ?> a <?= esc($s['hora_fin_estimada'] ? date('H:i', strtotime($s['hora_fin_estimada'])) : '—') ?></dd></div>
                    <div><dt>Unidad</dt><dd><?= esc($s['matricula'] ? (($s['identificador_interno'] ? $s['identificador_interno'] . ' · ' : '') . $s['matricula']) : 'Sin asignar') ?></dd></div>
                    <div><dt>Chofer</dt><dd><?= esc($s['chofer'] ?? 'Sin asignar') ?></dd></div>
                    <div><dt>Acompañante</dt><dd><?= esc($s['acompanante'] ?? 'Sin acompañante') ?></dd></div>
                    <div><dt>Inicio real</dt><dd><?= esc(fechaCorta($s['hora_real'])) ?></dd></div>
                    <div><dt>Finalización</dt><dd><?= esc(fechaCorta($s['hora_retorno'])) ?></dd></div>
                </dl>
                <?php foreach ($entregas as $e): ?>
                    <hr class="separador">
                    <p class="form-label">Entrega registrada</p>
                    <p><?= esc($e['recibido_por_nombre']) ?><?= $e['recibido_por_cargo'] ? ' (' . esc($e['recibido_por_cargo']) . ')' : '' ?> · <?= esc(fechaCorta($e['fecha_hora'])) ?> · entregó <?= esc($e['entregado_por_nombre']) ?>
                        · <?= $e['conforme'] ? 'Conforme' : 'Con observaciones' ?><?= $e['precinto_intacto'] !== null ? ' · precinto ' . ($e['precinto_intacto'] ? 'intacto' : 'dañado') : '' ?></p>
                    <?php if ($e['observacion']): ?><p class="texto-pequeno"><?= esc($e['observacion']) ?></p><?php endif; ?>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </div>

    <section class="card">
        <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">timeline</span></div><h2 class="card-title">Registro de actividad</h2></div>
        <div class="timeline">
            <?php foreach ($historial as $h):
                $codigo = $h['sol_codigo'] ?? $h['tr_codigo'];
                $clase = match ($codigo) { 'RECHAZADA', 'CANCELADA', 'CANCELADO' => 'dot-error', 'FINALIZADO', 'APROBADA' => 'dot-success', 'PENDIENTE' => 'dot-gris', default => '' };
                $titulo = $h['sol_nombre'] ? 'Solicitud: ' . $h['sol_nombre'] : 'Traslado: ' . $h['tr_nombre'];
                if ($h['sol_codigo'] === 'PENDIENTE' && $h['estado_anterior'] === 'PENDIENTE') { $titulo = 'Solicitud: datos modificados'; $h['estado_anterior'] = null; $clase = 'dot-info'; } ?>
                <div class="timeline-item">
                    <div class="timeline-line"></div>
                    <div class="timeline-dot <?= $clase ?>"><span class="material-symbols-outlined">fiber_manual_record</span></div>
                    <div class="timeline-content">
                        <span class="time"><?= esc(fechaCorta($h['fecha_hora'])) ?></span>
                        <span class="title"><?= esc($titulo) ?></span>
                        <span class="desc"><?= esc($h['usuario']) ?><?= $h['estado_anterior'] ? ' · desde ' . esc(str_replace('_', ' ', mb_strtolower($h['estado_anterior']))) : '' ?></span>
                        <?php if ($h['observacion']): ?><span class="desc"><?= esc($h['observacion']) ?></span><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if ($historial === []): ?><p class="texto-pequeno">Sin movimientos registrados.</p><?php endif; ?>
        </div>
    </section>
</div>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
