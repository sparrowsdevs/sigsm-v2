/* Gestión de flota: historial, cambio de estado e indisponibilidades. */
(function () {
    'use strict';
    const URL = '../Controlador/procesar-flota.php';

    function celda(texto) {
        const td = document.createElement('td');
        td.textContent = texto == null || texto === '' ? '—' : texto;
        return td;
    }

    async function verHistorial(tr) {
        document.getElementById('tituloHistorial').textContent = 'Historial — ' + tr.dataset.nombre;
        const cuerpo = document.getElementById('cuerpoHistorial');
        const lista = document.getElementById('listaIndisp');
        cuerpo.innerHTML = '';
        lista.textContent = 'Cargando…';
        SIGSM.abrirModal('modalHistorial');
        const r = await SIGSM.post(URL, { accion: 'historial', id_vehiculo: tr.dataset.id });
        if (!r.exito) { lista.textContent = r.mensaje; return; }
        lista.textContent = '';
        if (r.indisponibilidades.length === 0) { lista.textContent = 'Sin franjas vigentes.'; }
        r.indisponibilidades.forEach(function (i) {
            const p = document.createElement('p');
            p.textContent = i.inicio + ' a ' + i.fin + ' · ' + i.motivo + (i.obs ? ' · ' + i.obs : '') + ' · ' + i.por + ' ';
            if (window.PUEDE_ANULAR_INDISP) {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'btn btn-outline-sm';
                b.textContent = 'Anular';
                b.addEventListener('click', async function () {
                    const res = await SIGSM.post(URL, { accion: 'anular-indisponibilidad', id_indisponibilidad: i.id });
                    SIGSM.aviso(res.mensaje, res.exito ? 'exito' : 'error');
                    if (res.exito) { setTimeout(function () { location.reload(); }, 600); }
                });
                p.appendChild(b);
            }
            lista.appendChild(p);
        });
        r.historial.forEach(function (h) {
            const tr2 = document.createElement('tr');
            tr2.appendChild(celda(h.fecha));
            tr2.appendChild(celda(h.campo.replace(/_/g, ' ') + (h.obs ? ' — ' + h.obs : '')));
            tr2.appendChild(celda(h.antes));
            tr2.appendChild(celda(h.despues));
            tr2.appendChild(celda(h.usuario));
            cuerpo.appendChild(tr2);
        });
    }

    document.addEventListener('click', function (e) {
        const b = e.target.closest('[data-accion]');
        if (!b) { return; }
        const tr = b.closest('tr');
        if (b.dataset.accion === 'historial') { verHistorial(tr); }
        if (b.dataset.accion === 'estado') {
            document.getElementById('estadoId').value = tr.dataset.id;
            document.getElementById('estadoOp').value = tr.dataset.estado;
            document.getElementById('estadoLimp').value = tr.dataset.limpieza;
            document.getElementById('estadoObs').value = '';
            document.getElementById('tituloEstado').textContent = 'Estado — ' + tr.dataset.nombre;
            SIGSM.abrirModal('modalEstado');
        }
        if (b.dataset.accion === 'indisponibilidad') {
            document.getElementById('indispId').value = tr.dataset.id;
            document.getElementById('tituloIndisp').textContent = 'Indisponibilidad — ' + tr.dataset.nombre;
            SIGSM.abrirModal('modalIndisp');
        }
    });
    ['formEstado', 'formIndisp'].forEach(function (id) {
        const f = document.getElementById(id);
        if (f) { SIGSM.enviarFormulario(f, URL); }
    });
})();
