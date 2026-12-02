<?php
/* Administración de vehículos: alta, edición, baja lógica (matrícula única, tipo, identificador interno). */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/FlotaModelo.php';

$auth = new AuthController();
$auth->protegerVista('flota.vehiculo.gestionar');
$paginaActual = 'vehiculos';
$tituloPagina = 'Administración de vehículos';

$modelo = new FlotaModelo();
$unidades = $modelo->listar(true);
$tipos = $modelo->tiposVehiculo();

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Administración de vehículos</h1>
        <p class="page-subtitle">Alta y edición de las unidades de la flota. La cantidad de unidades no tiene un límite fijo.</p>
    </div>
    <div class="acciones-cabecera"><button class="btn btn-primary" type="button" id="btnNuevo"><span class="material-symbols-outlined">add</span> Nueva unidad</button></div>
</div>
<section class="table-section">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Identificador</th><th>Matrícula</th><th>Tipo</th><th>Estado operativo</th><th>Observaciones</th><th>Activa</th><th class="text-right">Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($unidades as $u): ?>
                <tr class="<?= $u['activo'] ? '' : 'row-completed' ?>">
                    <td class="td-title"><?= esc($u['identificador_interno'] ?? '—') ?></td>
                    <td><?= esc($u['matricula']) ?></td>
                    <td><?= esc($u['tipo']) ?></td>
                    <td><?= esc($u['estado_nombre']) ?></td>
                    <td class="texto-pequeno"><?= esc($u['observaciones'] ?? '') ?></td>
                    <td><?= $u['activo'] ? '<span class="badge badge-success">Sí</span>' : '<span class="badge badge-gray">Baja</span>' ?></td>
                    <td class="text-right acciones-fila">
                        <button class="icon-btn-small" type="button" data-editar='<?= esc(json_encode(['id_vehiculo' => (int) $u['id_vehiculo'], 'identificador_interno' => $u['identificador_interno'], 'matricula' => $u['matricula'], 'id_tipo_vehiculo' => (int) $u['id_tipo_vehiculo'], 'observaciones' => $u['observaciones'], 'activo' => (int) $u['activo']], JSON_UNESCAPED_UNICODE)) ?>' title="Editar"><span class="material-symbols-outlined">edit</span></button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<div class="modal-fondo" id="modalVehiculo" hidden>
    <div class="modal-caja" role="dialog" aria-modal="true" aria-labelledby="tituloVehiculo">
        <div class="modal-cabecera"><h2 id="tituloVehiculo">Unidad</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formVehiculo" novalidate>
            <input type="hidden" name="accion" id="vAccion" value="crear"><input type="hidden" name="id_vehiculo" id="vId">
            <div class="input-grid">
                <div class="form-group"><label class="form-label" for="vIdent">Identificador interno</label><input class="form-control" id="vIdent" name="identificador_interno" maxlength="30" placeholder="Ej.: Móvil 6"></div>
                <div class="form-group"><label class="form-label" for="vMat">Matrícula *</label><input class="form-control" id="vMat" name="matricula" maxlength="15" required placeholder="Ej.: SAM-1234"></div>
                <div class="form-group"><label class="form-label" for="vTipo">Tipo *</label>
                    <select class="form-control" id="vTipo" name="id_tipo_vehiculo" required><?php foreach ($tipos as $t): ?><option value="<?= (int) $t['id_tipo_vehiculo'] ?>"><?= esc($t['nombre']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group grupo-activo"><label class="form-label" for="vActivo">Situación</label>
                    <select class="form-control" id="vActivo" name="activo"><option value="1">Activa</option><option value="0">Dada de baja</option></select></div>
                <div class="form-group span-2"><label class="form-label" for="vObs">Observaciones</label><textarea class="form-control" id="vObs" name="observaciones" maxlength="500"></textarea></div>
            </div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-primary" type="submit">Guardar</button></div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const f = document.getElementById('formVehiculo');
    function abrir(d) {
        f.reset();
        document.getElementById('vAccion').value = d ? 'actualizar' : 'crear';
        document.getElementById('tituloVehiculo').textContent = d ? 'Editar unidad' : 'Nueva unidad';
        document.querySelector('.grupo-activo').classList.toggle('campo-oculto', !d);
        if (d) {
            document.getElementById('vId').value = d.id_vehiculo;
            document.getElementById('vIdent').value = d.identificador_interno || '';
            document.getElementById('vMat').value = d.matricula;
            document.getElementById('vTipo').value = d.id_tipo_vehiculo;
            document.getElementById('vObs').value = d.observaciones || '';
            document.getElementById('vActivo').value = String(d.activo);
        }
        SIGSM.abrirModal('modalVehiculo');
    }
    document.getElementById('btnNuevo').addEventListener('click', function () { abrir(null); });
    document.querySelectorAll('[data-editar]').forEach(function (b) { b.addEventListener('click', function () { abrir(JSON.parse(b.dataset.editar)); }); });
    SIGSM.enviarFormulario(f, '../Controlador/procesar-flota.php');
});
</script>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
