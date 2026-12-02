/*
 * 2.0.6 — Modificación de una solicitud pendiente desde «Ver detalle» (bandeja) o desde el seguimiento.
 * Delegado en document: el formulario puede llegar dentro de la ventana de detalle (contenido cargado por sigsm.js).
 * Valida en el navegador lo básico; el servidor vuelve a validar todo (acción «modificar»).
 */
(function () {
    'use strict';
    const URL_SOLICITUD = '/Modulo%20Ambulancias/Controlador/procesar-solicitud.php';

    function alternar(form, abrir) {
        const boton = form.parentNode.querySelector('[data-editar-abrir]');
        form.hidden = !abrir;
        if (boton) { boton.hidden = abrir; boton.setAttribute('aria-expanded', abrir ? 'true' : 'false'); }
        if (abrir) { const p = form.querySelector('select, input:not([type=hidden])'); if (p) { p.focus(); } }
    }

    function aplicarModo(fieldset) {
        const elegido = fieldset.querySelector('input[type=radio]:checked');
        fieldset.querySelectorAll('[data-modo]').forEach(function (b) {
            const activo = elegido && b.dataset.modo === elegido.value;
            b.hidden = !activo;
            b.querySelectorAll('input, select').forEach(function (c) { c.disabled = !activo; });
        });
    }

    function error(form, texto) {
        const caja = form.querySelector('.mensaje-error');
        caja.textContent = texto;
        caja.hidden = !texto;
        if (texto) { caja.scrollIntoView({ block: 'nearest' }); }
    }

    function validar(form) {
        if (!form.querySelector('[name=fecha_hora]').value) { return 'Indique la fecha y hora solicitadas.'; }
        const motivo = form.querySelector('[name=motivo]').value.trim();
        if (motivo.length < 5) { return 'Indique el motivo de la modificación (al menos 5 caracteres).'; }
        const detalle = form.querySelector('[name=detalle_carga]');
        if (detalle && detalle.required && detalle.value.trim().length < 3) { return 'Describa qué se traslada.'; }
        for (const pref of ['origen', 'destino']) {
            const modo = form.querySelector('input[name=' + pref + '_modo]:checked').value;
            if (modo === 'institucional' && !form.querySelector('[name=id_' + pref + ']').value) { return 'Seleccione el lugar de ' + pref + '.'; }
            if (modo === 'direccion') {
                if (form.querySelector('[name=' + pref + '_calle]').value.trim().length < 3) { return 'Indique la calle del ' + pref + '.'; }
                if (!/^(\d{1,6}( ?(bis|[a-z]))?|s\/n)$/i.test(form.querySelector('[name=' + pref + '_numero]').value.trim())) { return 'Número de puerta del ' + pref + ' no válido (ej.: 1453, 1453 bis o S/N).'; }
                if (form.querySelector('[name=' + pref + '_localidad]').value.trim().length < 2) { return 'Indique la localidad del ' + pref + '.'; }
            }
        }
        return '';
    }

    document.addEventListener('click', function (e) {
        const abrir = e.target.closest('[data-editar-abrir]');
        if (abrir) { const f = abrir.parentNode.querySelector('form[data-editar-solicitud]'); if (f) { f.querySelectorAll('[data-ubicacion-edicion]').forEach(aplicarModo); alternar(f, true); } return; }
        const cancelar = e.target.closest('[data-editar-cancelar]');
        if (cancelar) { const f = cancelar.closest('form[data-editar-solicitud]'); f.reset(); error(f, ''); alternar(f, false); }
    });
    document.addEventListener('change', function (e) {
        const fs = e.target.closest('[data-ubicacion-edicion]');
        if (fs && e.target.type === 'radio') { aplicarModo(fs); }
    });
    document.addEventListener('submit', async function (e) {
        const form = e.target.closest('form[data-editar-solicitud]');
        if (!form) { return; }
        e.preventDefault();
        const problema = validar(form);
        if (problema) { error(form, problema); return; }
        error(form, '');
        const boton = form.querySelector('[type=submit]');
        boton.disabled = true;
        const r = await SIGSM.post(URL_SOLICITUD, new FormData(form));
        boton.disabled = false;
        if (!r.exito) { error(form, r.mensaje || 'No se pudieron guardar los cambios.'); return; }
        SIGSM.aviso(r.mensaje);
        if (form.closest('#detalleCuerpo')) {
            // Dentro de la ventana de la bandeja: se recarga el detalle y la lista, sin salir de la pantalla
            SIGSM.recargarDetalle();
            const filtros = document.getElementById('filtrosBandeja');
            if (filtros) { SIGSM.recargarFiltros(filtros); }
        } else {
            setTimeout(function () { window.location.reload(); }, 700);
        }
    });
})();
