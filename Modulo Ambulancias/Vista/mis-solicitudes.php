<?php
/* Mis solicitudes: lo que pidió el usuario, su estado y la resolución. */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/SolicitudModelo.php';
require_once __DIR__ . '/parciales.php';

$auth = new AuthController();
$auth->protegerVista('traslados.solicitud.crear');
$paginaActual = 'mis-solicitudes';
$tituloPagina = 'Mis solicitudes';

$modelo = new SolicitudModelo();
$estado = is_string($_GET['estado'] ?? null) ? $_GET['estado'] : '';
$estadosValidos = array_column($modelo->estadosSolicitud(), 'nombre', 'codigo');
$filtros = ['estado' => array_key_exists($estado, $estadosValidos) ? $estado : ''];
$paginacion = Paginacion::desdeUrl($modelo->contarListado('s.id_usuario_solicita = :yo', [':yo' => $auth->idUsuario()], $filtros), 20);
$solicitudes = $modelo->listar('s.id_usuario_solicita = :yo', [':yo' => $auth->idUsuario()], $filtros, $paginacion->porPagina, $paginacion->offset);
$puedeCancelar = Autorizacion::puede('traslados.solicitud.cancelar');
$conteo = [];
foreach (array_keys($estadosValidos) as $c) {
    $conteo[$c] = $modelo->contar('s.id_usuario_solicita = :yo', [':yo' => $auth->idUsuario()], $c);
}

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Mis solicitudes</h1>
        <p class="page-subtitle">Solicitudes de traslado que usted registró y en qué etapa se encuentran.</p>
    </div>
    <div class="acciones-cabecera">
        <a class="btn btn-primary" href="form-traslado.php"><span class="material-symbols-outlined">add</span> Nueva solicitud</a>
    </div>
</div>

<nav class="pestanas" aria-label="Filtrar por estado">
    <a class="<?= $filtros['estado'] === '' ? 'activa' : '' ?>" href="mis-solicitudes.php">Todas (<?= array_sum($conteo) ?>)</a>
    <?php foreach ($estadosValidos as $codigo => $nombre): ?>
        <a class="<?= $filtros['estado'] === $codigo ? 'activa' : '' ?>" href="?estado=<?= esc($codigo) ?>"><?= esc($nombre) ?> (<?= $conteo[$codigo] ?>)</a>
    <?php endforeach; ?>
</nav>

<section class="table-section">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Solicitud</th><th>Tipo y objeto</th><th>Origen → destino</th><th>Fecha solicitada</th><th>Solicitud</th><th>Traslado</th><th>Resolución</th><th class="text-right">Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($solicitudes as $s): ?>
                <tr>
                    <td class="td-title"><a href="<?= esc(enlaceDetalle((int) $s['id_solicitud'])) ?>"><?= esc(SolicitudModelo::codigo((int) $s['id_solicitud'])) ?></a>
                        <p class="td-subtitle"><?= esc(fechaCorta($s['fecha_creacion'])) ?></p></td>
                    <td><p class="td-title"><?= esc($s['tipo_nombre']) ?></p><p class="td-subtitle"><?= esc(objetoTrasladado($s)) ?></p><?= chipsSolicitud($s) ?></td>
                    <td><?= esc($s['origen']) ?><br><span class="texto-pequeno">→ <?= esc($s['destino']) ?></span></td>
                    <td><?= esc(fechaCorta($s['fecha_hora_solicitada'])) ?></td>
                    <td><?= badgeSolicitud($s['estado_codigo'], $s['estado_nombre']) ?></td>
                    <td><?= badgeTraslado($s['traslado_codigo'], $s['traslado_estado']) ?>
                        <?php if ($s['matricula']): ?><p class="td-subtitle"><?= esc(($s['identificador_interno'] ? $s['identificador_interno'] . ' · ' : '') . $s['matricula']) ?></p><?php endif; ?></td>
                    <td><?php if ($s['resuelto_por']): ?><p class="td-subtitle"><?= esc($s['resuelto_por']) ?> · <?= esc(fechaCorta($s['fecha_resolucion'])) ?></p><?php endif; ?>
                        <?php if ($s['observacion_resolucion']): ?><p class="texto-pequeno"><?= esc($s['observacion_resolucion']) ?></p><?php endif; ?></td>
                    <td class="text-right acciones-fila">
                        <a class="icon-btn-small" href="<?= esc(enlaceDetalle((int) $s['id_solicitud'])) ?>" title="Ver seguimiento"><span class="material-symbols-outlined">visibility</span></a>
                        <?php if ($puedeCancelar && $s['estado_codigo'] === 'PENDIENTE'): ?>
                            <button class="icon-btn-small icon-btn-peligro" type="button" data-cancelar="<?= (int) $s['id_solicitud'] ?>" data-codigo="<?= esc(SolicitudModelo::codigo((int) $s['id_solicitud'])) ?>" title="Cancelar solicitud"><span class="material-symbols-outlined">cancel</span></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($solicitudes === []): ?>
                <tr><td class="tabla-vacia" colspan="8"><span class="material-symbols-outlined">assignment</span><p>No hay solicitudes para mostrar.</p></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= $paginacion->html('solicitud(es)', $filtros) ?>
</section>

<div class="modal-fondo" id="modalCancelar" hidden>
    <div class="modal-caja modal-chica" role="dialog" aria-modal="true" aria-labelledby="tituloCancelar">
        <div class="modal-cabecera"><h2 id="tituloCancelar">Cancelar solicitud</h2>
            <button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formCancelar" novalidate>
            <input type="hidden" name="accion" value="cancelar"><input type="hidden" name="id_solicitud" id="cancelarId">
            <p class="modal-resumen" id="cancelarResumen"></p>
            <div class="form-group"><label class="form-label" for="cancelarMotivo">Motivo <span class="requerido">*</span></label>
                <textarea class="form-control" id="cancelarMotivo" name="motivo" maxlength="1000" required></textarea></div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-peligro" type="submit">Cancelar solicitud</button></div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-cancelar]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.getElementById('cancelarId').value = b.dataset.cancelar;
            document.getElementById('cancelarResumen').textContent = 'Solicitud ' + b.dataset.codigo + '. Esta acción no se puede deshacer.';
            SIGSM.abrirModal('modalCancelar');
        });
    });
    SIGSM.enviarFormulario(document.getElementById('formCancelar'), '../Controlador/procesar-solicitud.php');
});
</script>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
