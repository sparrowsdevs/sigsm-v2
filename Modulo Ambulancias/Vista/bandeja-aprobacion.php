<?php
/*
 * Bandeja de aprobación: solicitudes PENDIENTES dentro del alcance del responsable,
 * ordenadas por prioridad, fecha especial y fecha solicitada.
 * Las solicitudes propias se muestran deshabilitadas (no se pueden autoaprobar).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/SolicitudModelo.php';
require_once __DIR__ . '/parciales.php';

$auth = new AuthController();
$auth->protegerVista('traslados.solicitud.aprobar');
$paginaActual = 'bandeja';
$tituloPagina = 'Bandeja de aprobación';
$scriptsExtra = ['/Modulo%20Ambulancias/Vista/assets/js/solicitud-edicion.js'];   // edición desde «Ver detalle» (2.0.6)

$modelo = new SolicitudModelo();
$p = [];
$cond = Autorizacion::condicionAlcance('traslados.solicitud.aprobar', 's.id_usuario_solicita', 's.id_area_solicitante', $p);
$tipo = is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : '';
$soloEspeciales = ($_GET['especiales'] ?? '') === '1';
$filtroBandeja = ['estado' => 'PENDIENTE', 'tipo' => $tipo, 'solo_especiales' => $soloEspeciales, 'orden' => 'bandeja'];
$paginacion = Paginacion::desdeUrl($modelo->contarListado($cond, $p, $filtroBandeja), 25);
$solicitudes = $modelo->listar($cond, $p, $filtroBandeja, $paginacion->porPagina, $paginacion->offset);
$yo = $auth->idUsuario();
$alcance = Autorizacion::alcance('traslados.solicitud.aprobar');

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Bandeja de aprobación</h1>
        <p class="page-subtitle">Solicitudes pendientes <?= $alcance === 'global' ? 'de todas las áreas' : 'de su área' ?>. Revise cada una y apruébela o recházela con su observación.</p>
    </div>
</div>

<section class="table-section">
    <form class="filtros-linea" method="get" id="filtrosBandeja" data-filtro-vivo="resultadosBandeja">
        <div class="form-group"><label class="form-label" for="fTipo">Tipo</label>
            <select class="form-control" id="fTipo" name="tipo"><option value="">Todos</option>
                <?php foreach ($modelo->tiposTraslado(false) as $t): ?><option value="<?= esc($t['codigo']) ?>"<?= $tipo === $t['codigo'] ? ' selected' : '' ?>><?= esc($t['nombre']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="form-group"><label class="casilla"><input type="checkbox" name="especiales" value="1"<?= $soloEspeciales ? ' checked' : '' ?>> Solo fechas especiales</label></div>
        <div class="form-group acciones-filtro"><button class="btn btn-outline-sm solo-sin-js" type="submit">Aplicar</button><a class="btn btn-outline-sm" href="bandeja-aprobacion.php" data-limpiar-filtros="filtrosBandeja">Limpiar filtros</a></div>
    </form>
    <div id="resultadosBandeja">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Solicitud</th><th>Tipo y objeto</th><th>Origen → destino</th><th>Fecha solicitada</th><th>Solicitante</th><th class="text-right">Resolución</th></tr></thead>
            <tbody>
            <?php foreach ($solicitudes as $s):
                $propia = (int) $s['id_usuario_solicita'] === $yo;
                $codigo = SolicitudModelo::codigo((int) $s['id_solicitud']); ?>
                <tr>
                    <td class="td-title"><a href="<?= esc(enlaceDetalle((int) $s['id_solicitud'])) ?>"><?= esc($codigo) ?></a><p class="td-subtitle">Creada <?= esc(fechaCorta($s['fecha_creacion'])) ?></p></td>
                    <td><p class="td-title"><?= esc($s['tipo_nombre']) ?></p><p class="td-subtitle"><?= esc(objetoTrasladado($s)) ?></p><?= chipsSolicitud($s) ?></td>
                    <td><?= esc($s['origen']) ?><br><span class="texto-pequeno">→ <?= esc($s['destino']) ?></span></td>
                    <td><?= esc(fechaCorta($s['fecha_hora_solicitada'])) ?></td>
                    <td><?= esc($s['solicitante']) ?><p class="td-subtitle"><?= esc($s['area_nombre'] ?? 'Sin área') ?></p></td>
                    <td class="text-right acciones-fila">
                        <a class="btn btn-outline-sm" href="<?= esc(enlaceDetalle((int) $s['id_solicitud'])) ?>" data-detalle-modal data-titulo="<?= esc($codigo) ?>">Ver detalle</a>
                        <?php if ($propia): ?>
                            <span class="badge badge-gray" title="Nadie puede aprobar su propia solicitud">Solicitud propia</span>
                        <?php else: ?>
                            <button class="btn btn-exito" type="button" data-resolver="aprobar" data-id="<?= (int) $s['id_solicitud'] ?>" data-codigo="<?= esc($codigo) ?>">Aprobar</button>
                            <button class="btn btn-peligro" type="button" data-resolver="rechazar" data-id="<?= (int) $s['id_solicitud'] ?>" data-codigo="<?= esc($codigo) ?>">Rechazar</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($solicitudes === []): ?>
                <tr><td class="tabla-vacia" colspan="6"><span class="material-symbols-outlined">task_alt</span><p>No hay solicitudes pendientes.</p></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= $paginacion->html('solicitud(es) pendiente(s)', ['tipo' => $tipo, 'especiales' => $soloEspeciales ? '1' : '']) ?>
    </div>
</section>

<div class="modal-fondo" id="modalResolver" hidden>
    <div class="modal-caja" role="dialog" aria-modal="true" aria-labelledby="tituloResolver">
        <div class="modal-cabecera"><h2 id="tituloResolver">Resolver solicitud</h2>
            <button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formResolver" novalidate>
            <input type="hidden" name="accion" id="resolverAccion"><input type="hidden" name="id_solicitud" id="resolverId">
            <p class="modal-resumen" id="resolverResumen"></p>
            <div class="form-group"><label class="form-label" for="resolverObs" id="resolverEtiqueta">Observación</label>
                <textarea class="form-control" id="resolverObs" name="observacion" maxlength="1000"></textarea>
                <p class="ayuda-campo" id="resolverAyuda"></p></div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-primary" type="submit" id="resolverBoton">Confirmar</button></div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Delegado: la tabla se reemplaza al filtrar en tiempo real
    document.addEventListener('click', function (e) {
        const b = e.target.closest('[data-resolver]');
        if (b) {
            const aprobar = b.dataset.resolver === 'aprobar';
            document.getElementById('resolverAccion').value = b.dataset.resolver;
            document.getElementById('resolverId').value = b.dataset.id;
            document.getElementById('tituloResolver').textContent = (aprobar ? 'Aprobar ' : 'Rechazar ') + b.dataset.codigo;
            document.getElementById('resolverResumen').textContent = aprobar
                ? 'Al aprobar se generará el traslado, que quedará «Por asignar» en Planificación.'
                : 'El solicitante verá el motivo del rechazo.';
            document.getElementById('resolverEtiqueta').textContent = aprobar ? 'Observación (opcional)' : 'Motivo del rechazo (obligatorio)';
            document.getElementById('resolverAyuda').textContent = aprobar ? '' : 'Mínimo 5 caracteres.';
            const boton = document.getElementById('resolverBoton');
            boton.textContent = aprobar ? 'Aprobar' : 'Rechazar';
            boton.className = 'btn ' + (aprobar ? 'btn-exito' : 'btn-peligro');
            document.getElementById('resolverObs').value = '';
            SIGSM.abrirModal('modalResolver');
        }
    });
    SIGSM.enviarFormulario(document.getElementById('formResolver'), '../Controlador/procesar-solicitud.php');
});
</script>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
