<?php
/*
 * 2.0.6 — Formulario de modificación de una solicitud PENDIENTE (lo incluye seguimiento.php solo si el usuario
 * puede aprobarla: pendiente, dentro de su alcance y no propia). El servidor vuelve a verificar todo
 * (procesar-solicitud.php, acción «modificar»). Campos protegidos: ver SolicitudModelo::modificarPendiente().
 * Variables: $s, $editable, $modelo, $id, $origen, $destino.
 */
if (get_included_files()[0] === __FILE__) { // abierto directo por URL: no es una página
    http_response_code(404);
    exit;
}
$prioridades = $modelo->prioridades();
$elementos = $modelo->tiposElemento();
$lugares = $modelo->ubicacionesInstitucionales();
$fhActual = date('Y-m-d\TH:i', strtotime((string) $editable['fecha_hora_solicitada']));
$ahora = new DateTimeImmutable();
$minimo = new DateTimeImmutable(min($fhActual, $ahora->format('Y-m-d\TH:i')));
$bloqueUbicacion = static function (string $pref, string $rotulo, array $actual) use ($lugares): string {
    ob_start(); ?>
    <fieldset class="edicion-ubicacion span-2" data-ubicacion-edicion>
        <legend class="form-label"><?= esc($rotulo) ?></legend>
        <div class="opciones-ubicacion">
            <label class="casilla"><input type="radio" name="<?= $pref ?>_modo" value="actual" checked> Mantener: <?= esc($actual['es_institucional'] ? $actual['nombre'] : 'dirección particular (' . $actual['nombre'] . ')') ?></label>
            <label class="casilla"><input type="radio" name="<?= $pref ?>_modo" value="institucional"> Otro lugar del Hospital / institución</label>
            <label class="casilla"><input type="radio" name="<?= $pref ?>_modo" value="direccion"> Otra dirección</label>
        </div>
        <div class="input-grid" data-modo="institucional" hidden>
            <div class="form-group span-2"><label class="form-label" for="ed_<?= $pref ?>_id">Lugar</label>
                <select class="form-control" id="ed_<?= $pref ?>_id" name="id_<?= $pref ?>"><option value="">Seleccione…</option>
                    <?php foreach ($lugares as $l): ?><option value="<?= (int) $l['id_ubicacion'] ?>"><?= esc($l['nombre']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="input-grid" data-modo="direccion" hidden>
            <div class="form-group"><label class="form-label" for="ed_<?= $pref ?>_calle">Calle principal</label><input class="form-control" id="ed_<?= $pref ?>_calle" name="<?= $pref ?>_calle" maxlength="150"></div>
            <div class="form-group"><label class="form-label" for="ed_<?= $pref ?>_numero">Número de puerta</label><input class="form-control" id="ed_<?= $pref ?>_numero" name="<?= $pref ?>_numero" maxlength="12" placeholder="1453, 1453 bis o S/N"></div>
            <div class="form-group"><label class="form-label" for="ed_<?= $pref ?>_esquina">Esquina</label><input class="form-control" id="ed_<?= $pref ?>_esquina" name="<?= $pref ?>_esquina" maxlength="150"></div>
            <div class="form-group"><label class="form-label" for="ed_<?= $pref ?>_localidad">Localidad</label><input class="form-control" id="ed_<?= $pref ?>_localidad" name="<?= $pref ?>_localidad" maxlength="100" value="Montevideo"></div>
            <div class="form-group span-2"><label class="form-label" for="ed_<?= $pref ?>_referencia">Referencia</label><input class="form-control" id="ed_<?= $pref ?>_referencia" name="<?= $pref ?>_referencia" maxlength="255"></div>
        </div>
    </fieldset>
    <?php return (string) ob_get_clean();
};
?>
<div class="edicion-solicitud">
    <button class="btn btn-outline-sm" type="button" data-editar-abrir aria-expanded="false" aria-controls="formEditarSolicitud">
        <span class="material-symbols-outlined">edit</span> Modificar datos antes de resolver</button>
    <form id="formEditarSolicitud" class="form-edicion" data-editar-solicitud novalidate hidden>
        <input type="hidden" name="accion" value="modificar">
        <input type="hidden" name="id_solicitud" value="<?= (int) $id ?>">
        <p class="texto-pequeno">Puede corregir los datos operativos. El tipo de traslado, el paciente, el solicitante y la documentación confidencial no se modifican. Cada cambio queda en el registro de actividad y en la auditoría.</p>
        <div class="input-grid">
            <div class="form-group"><label class="form-label" for="ed_prioridad">Prioridad *</label>
                <select class="form-control" id="ed_prioridad" name="id_prioridad" required>
                    <?php foreach ($prioridades as $p): ?><option value="<?= (int) $p['id_prioridad'] ?>"<?= (int) $p['id_prioridad'] === (int) $editable['id_prioridad'] ? ' selected' : '' ?>><?= esc($p['nombre']) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label" for="ed_fecha">Fecha y hora solicitadas *</label>
                <input class="form-control" id="ed_fecha" name="fecha_hora" type="datetime-local" value="<?= esc($fhActual) ?>" <?= Fechas::atributosHora($minimo) ?> required></div>
            <?php if ($editable['requiere_equipamiento']): ?>
                <div class="form-group"><label class="form-label" for="ed_elemento">Equipamiento *</label>
                    <select class="form-control" id="ed_elemento" name="id_tipo_elemento" required>
                        <?php foreach ($elementos as $e): ?><option value="<?= (int) $e['id_tipo_elemento'] ?>"<?= (int) $e['id_tipo_elemento'] === (int) $editable['id_tipo_elemento'] ? ' selected' : '' ?>><?= esc($e['nombre']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <div class="form-group"><label class="casilla" style="margin-top:28px"><input type="checkbox" name="con_retorno" value="1"<?= $editable['con_retorno'] ? ' checked' : '' ?>> El traslado incluye retorno al origen</label></div>
            <?= $bloqueUbicacion('origen', 'Origen', $origen) ?>
            <?= $bloqueUbicacion('destino', 'Destino', $destino) ?>
            <?php if (!$editable['requiere_paciente'] || $editable['detalle_carga'] !== null): ?>
                <div class="form-group span-2"><label class="form-label" for="ed_detalle">Qué se traslada<?= $editable['requiere_descripcion_carga'] ? ' *' : '' ?></label>
                    <textarea class="form-control" id="ed_detalle" name="detalle_carga" maxlength="500"<?= $editable['requiere_descripcion_carga'] ? ' required minlength="3"' : '' ?>><?= esc($editable['detalle_carga'] ?? '') ?></textarea></div>
            <?php endif; ?>
            <div class="form-group span-2"><label class="form-label" for="ed_obs">Observaciones</label>
                <textarea class="form-control" id="ed_obs" name="observaciones" maxlength="1000"><?= esc($editable['observaciones'] ?? '') ?></textarea></div>
            <div class="form-group span-2"><label class="form-label" for="ed_motivo">Motivo de la modificación *</label>
                <textarea class="form-control" id="ed_motivo" name="motivo" maxlength="500" minlength="5" required placeholder="Ej.: se coordinó otro horario con el servicio"></textarea></div>
        </div>
        <p class="mensaje-error" role="alert" hidden></p>
        <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-editar-cancelar>Cancelar</button>
            <button class="btn btn-primary" type="submit"><span class="material-symbols-outlined">save</span> Guardar cambios</button></div>
    </form>
</div>
