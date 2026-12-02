/*
 * Nueva solicitud de traslado (V2).
 * Muestra/oculta campos según las banderas del tipo de traslado y avisa si la fecha
 * es especial (consulta al servidor). La validación definitiva es SIEMPRE del servidor.
 */
(function () {
    'use strict';

    const URL = '../Controlador/procesar-solicitud.php';
    const form = document.getElementById('transfer-form');
    const tipo = document.getElementById('idTipoTraslado');
    const ayudaTipo = document.getElementById('ayudaTipo');
    const conf = document.getElementById('contieneConfidencial');
    const fecha = document.getElementById('fechaHora');
    const aviso = document.getElementById('avisoFechaEspecial');
    const error = document.getElementById('mensajeError');
    const exito = document.getElementById('mensajeExito');

    function mostrar(selector, visible) {
        document.querySelectorAll(selector).forEach(function (el) { el.classList.toggle('campo-oculto', !visible); });
    }

    function aplicarTipo() {
        const op = tipo.selectedOptions[0];
        const d = op && op.value ? op.dataset : {};
        mostrar('.grupo-paciente', d.paciente === '1');
        mostrar('.grupo-equipamiento', d.equipamiento === '1');
        mostrar('.grupo-carga', d.carga === '1');
        mostrar('.grupo-confidencial', d.confidencial === '1');
        if (d.confidencial !== '1') { conf.checked = false; }
        mostrar('.grupo-detalle-confidencial', conf.checked);
        ayudaTipo.textContent = d.descripcion || '';
    }

    function aplicarModo(bloque) {
        const modo = bloque.querySelector('input[type=radio]:checked').value;
        bloque.querySelector('.modo-institucional').classList.toggle('campo-oculto', modo !== 'institucional');
        bloque.querySelector('.modo-direccion').classList.toggle('campo-oculto', modo !== 'direccion');
    }

    tipo.addEventListener('change', aplicarTipo);
    conf.addEventListener('change', aplicarTipo);
    document.querySelectorAll('[data-ubicacion]').forEach(function (bloque) {
        bloque.querySelectorAll('input[type=radio]').forEach(function (r) { r.addEventListener('change', function () { aplicarModo(bloque); }); });
        aplicarModo(bloque);
    });
    aplicarTipo();

    let ultimaFecha = '';
    async function consultarFecha() {
        if (!fecha.value || fecha.value === ultimaFecha) { return; }
        ultimaFecha = fecha.value;
        const r = await SIGSM.post(URL, { accion: 'consultar-fecha', fecha_hora: fecha.value });
        if (r.exito && r.fecha_especial) {
            const fe = r.fecha_especial;
            let texto = 'La fecha corresponde a «' + fe.nombre + '» (fecha especial del calendario institucional).';
            if (fe.anticipacion_dias > 0) { texto += ' Se recomienda solicitar con ' + fe.anticipacion_dias + ' días de anticipación.'; }
            aviso.textContent = texto;
            aviso.hidden = false;
        } else {
            aviso.hidden = true;
        }
    }
    fecha.addEventListener('change', consultarFecha);
    fecha.addEventListener('blur', consultarFecha);

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        error.hidden = true;
        exito.hidden = true;
        if (!tipo.value) {
            error.textContent = 'Seleccione el tipo de traslado.';
            error.hidden = false;
            tipo.focus();
            return;
        }
        // Hay dos botones de envío (resumen y final del formulario): se deshabilitan ambos
        const botones = form.querySelectorAll('button[type=submit]');
        botones.forEach(function (b) { b.disabled = true; });
        const datos = new FormData(form);
        // No se envían los campos ocultos que no corresponden al tipo
        form.querySelectorAll('.campo-oculto input, .campo-oculto select, .campo-oculto textarea').forEach(function (c) {
            if (c.name && c.type !== 'radio') { datos.delete(c.name); }
        });
        const r = await SIGSM.post(URL, datos);
        botones.forEach(function (b) { b.disabled = false; });
        if (r.exito) {
            document.getElementById('textoExito').textContent = r.mensaje + (r.aviso ? ' ' + r.aviso : '');
            exito.hidden = false;
            form.reset();
            aplicarTipo();
            document.querySelectorAll('[data-ubicacion]').forEach(aplicarModo);
            aviso.hidden = true;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
            error.textContent = r.mensaje || 'No se pudo registrar la solicitud.';
            error.hidden = false;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });
})();
