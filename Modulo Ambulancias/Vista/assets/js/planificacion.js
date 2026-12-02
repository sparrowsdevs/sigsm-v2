/* Planificación de traslados: asignación con consulta de disponibilidad, ejecución y entrega. */
(function () {
    'use strict';
    const URL = '../Controlador/procesar-traslado.php';

    function fila(boton) { return boton.closest('tr'); }

    async function cargarDisponibilidad() {
        const sel = document.getElementById('asigVehiculo');
        const ini = document.getElementById('asigInicio').value;
        const fin = document.getElementById('asigFin').value;
        if (!ini || !fin) { return; }
        const actual = sel.dataset.actual || '';
        sel.innerHTML = '<option value="">Consultando disponibilidad…</option>';
        const r = await SIGSM.post(URL, { accion: 'disponibilidad', id_traslado: document.getElementById('asigId').value, inicio: ini, fin: fin, id_tipo_elemento: document.getElementById('asigElemento').value });
        sel.innerHTML = '';
        if (!r.exito) {
            sel.innerHTML = '<option value="">' + (r.mensaje || 'No se pudo consultar') + '</option>';
            return;
        }
        const vacio = document.createElement('option');
        vacio.value = '';
        vacio.textContent = 'Seleccione una unidad…';
        sel.appendChild(vacio);
        r.vehiculos.forEach(function (v) {
            const op = document.createElement('option');
            op.value = v.id_vehiculo;
            op.textContent = v.texto + (v.disponible ? '' : ' — ' + v.motivo);
            op.disabled = !v.disponible;
            if (String(v.id_vehiculo) === actual && v.disponible) { op.selected = true; }
            sel.appendChild(op);
        });
    }

    document.addEventListener('click', async function (e) {
        const b = e.target.closest('[data-accion]');
        if (!b) { return; }
        const tr = fila(b);
        const id = tr.dataset.id;
        const codigo = tr.dataset.codigo;
        switch (b.dataset.accion) {
            case 'asignar':
                document.getElementById('asigId').value = id;
                document.getElementById('asigElemento').value = tr.dataset.elemento !== '0' ? tr.dataset.elemento : '';
                document.getElementById('asigInicio').value = tr.dataset.inicio;
                document.getElementById('asigFin').value = tr.dataset.fin;
                document.getElementById('asigChofer').value = tr.dataset.chofer !== '0' ? tr.dataset.chofer : '';
                document.getElementById('asigAcomp').value = tr.dataset.acomp !== '0' ? tr.dataset.acomp : '';
                document.getElementById('asigVehiculo').dataset.actual = tr.dataset.vehiculo;
                document.getElementById('tituloAsignar').textContent = 'Asignar unidad y personal — ' + codigo;
                SIGSM.abrirModal('modalAsignar');
                cargarDisponibilidad();
                break;
            case 'iniciar':
                if (await SIGSM.confirmar('Iniciar ' + codigo, '¿Confirma que el traslado comienza ahora?', 'Iniciar')) {
                    const r = await SIGSM.post(URL, { accion: 'iniciar', id_traslado: id });
                    SIGSM.aviso(r.mensaje, r.exito ? 'exito' : 'error');
                    if (r.exito) { setTimeout(function () { location.reload(); }, 700); }
                }
                break;
            case 'finalizar': {
                const exige = tr.dataset.entrega === '1';
                document.getElementById('finId').value = id;
                document.getElementById('finReq').textContent = exige ? '*' : '(opcional)';
                document.getElementById('finResumen').textContent = codigo + (exige ? ': este traslado requiere registrar quién recibe.' : ': registre la entrega si corresponde.');
                document.querySelector('.grupo-precinto').classList.toggle('campo-oculto', tr.dataset.confidencial !== '1');
                SIGSM.abrirModal('modalFinalizar');
                break;
            }
            case 'desasignar':
            case 'cancelar':
                document.getElementById('motivoAccion').value = b.dataset.accion;
                document.getElementById('motivoId').value = id;
                document.getElementById('tituloMotivo').textContent = (b.dataset.accion === 'cancelar' ? 'Cancelar ' : 'Liberar asignación de ') + codigo;
                document.getElementById('motivoResumen').textContent = b.dataset.accion === 'cancelar'
                    ? 'El traslado quedará cancelado y la unidad liberada. No se puede deshacer.'
                    : 'El traslado volverá a «Por asignar» y la unidad quedará libre.';
                document.getElementById('motivoTexto').value = '';
                SIGSM.abrirModal('modalMotivo');
                break;
        }
    });

    ['asigInicio', 'asigFin'].forEach(function (idCampo) {
        const c = document.getElementById(idCampo);
        if (c) { c.addEventListener('change', cargarDisponibilidad); }
    });
    if (document.getElementById('formAsignar')) {
        SIGSM.enviarFormulario(document.getElementById('formAsignar'), URL);
        SIGSM.enviarFormulario(document.getElementById('formMotivo'), URL);
    }
    SIGSM.enviarFormulario(document.getElementById('formFinalizar'), URL);
})();
