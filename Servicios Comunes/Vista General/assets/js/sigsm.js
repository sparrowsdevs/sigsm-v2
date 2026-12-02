/*
 * Utilidades comunes de S.I.G.S.M. V2 (sin dependencias).
 *  - SIGSM.post(url, datos): POST con token CSRF; maneja sesión expirada.
 *  - SIGSM.aviso(texto, tipo): aviso flotante (mismo componente que V1).
 *  - Modales: [data-abrir="idModal"], [data-cerrar], tecla Escape.
 *  - SIGSM.confirmar(titulo, texto): Promise<boolean> con el modal de confirmación común.
 */
(function () {
    'use strict';

    const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function aviso(texto, tipo) {
        const caja = document.getElementById('aviso');
        if (!caja) { return; }
        caja.textContent = texto;
        caja.className = 'aviso-flotante ' + (tipo === 'error' ? 'aviso-error' : 'aviso-exito');
        caja.hidden = false;
        clearTimeout(aviso._t);
        aviso._t = setTimeout(function () { caja.hidden = true; }, tipo === 'error' ? 6000 : 3500);
    }

    async function post(url, datos) {
        const cuerpo = datos instanceof FormData ? datos : new FormData();
        if (!(datos instanceof FormData) && datos) {
            Object.keys(datos).forEach(function (k) {
                if (datos[k] !== undefined && datos[k] !== null) { cuerpo.append(k, datos[k]); }
            });
        }
        cuerpo.append('csrf', csrf);
        let respuesta;
        try {
            respuesta = await fetch(url, {
                method: 'POST',
                body: cuerpo,
                credentials: 'same-origin',
                headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' }
            });
        } catch (e) {
            return { exito: false, mensaje: 'No se pudo conectar con el servidor.' };
        }
        let json;
        try {
            json = await respuesta.json();
        } catch (e) {
            return { exito: false, mensaje: 'Respuesta inesperada del servidor (' + respuesta.status + ').' };
        }
        if (respuesta.status === 401) {
            aviso(json.mensaje || 'Su sesión expiró.', 'error');
            setTimeout(function () {
                window.location.href = '/index.php?volver=' + encodeURIComponent(window.location.pathname + window.location.search);
            }, 1200);
        }
        return json;
    }

    function abrirModal(id) {
        const modal = document.getElementById(id);
        if (!modal) { return; }
        modal.hidden = false;
        document.body.classList.add('modal-abierto');
        const foco = modal.querySelector('input:not([type=hidden]), select, textarea, button');
        if (foco) { foco.focus(); }
    }

    function cerrarModal(modal) {
        if (typeof modal === 'string') { modal = document.getElementById(modal); }
        if (!modal) { return; }
        modal.hidden = true;
        if (!document.querySelector('.modal-fondo:not([hidden])')) {
            document.body.classList.remove('modal-abierto');
        }
        const error = modal.querySelector('.mensaje-error');
        if (error) { error.hidden = true; }
    }

    document.addEventListener('click', function (e) {
        const abrir = e.target.closest('[data-abrir]');
        if (abrir) { abrirModal(abrir.getAttribute('data-abrir')); return; }
        const cerrar = e.target.closest('[data-cerrar]');
        if (cerrar) { cerrarModal(cerrar.closest('.modal-fondo')); return; }
        if (e.target.classList && e.target.classList.contains('modal-fondo')) { cerrarModal(e.target); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-fondo:not([hidden])').forEach(cerrarModal);
        }
    });

    function mostrarError(modalOId, texto) {
        const modal = typeof modalOId === 'string' ? document.getElementById(modalOId) : modalOId;
        const caja = modal && modal.querySelector('.mensaje-error');
        if (caja) { caja.textContent = texto; caja.hidden = false; } else { aviso(texto, 'error'); }
    }

    /** Confirmación con el modal común (#modalConfirmar). */
    function confirmar(titulo, texto, textoBoton) {
        const modal = document.getElementById('modalConfirmar');
        if (!modal) { return Promise.resolve(window.confirm(texto)); }
        modal.querySelector('#tituloConfirmar').textContent = titulo;
        modal.querySelector('#textoConfirmar').textContent = texto;
        const boton = modal.querySelector('#btnConfirmar');
        boton.textContent = textoBoton || 'Confirmar';
        abrirModal('modalConfirmar');
        return new Promise(function (resolver) {
            function limpiar(valor) {
                boton.removeEventListener('click', si);
                modal.removeEventListener('click', no);
                cerrarModal(modal);
                resolver(valor);
            }
            function si() { limpiar(true); }
            function no(e) { if (e.target.closest('[data-cerrar]') || e.target === modal) { limpiar(false); } }
            boton.addEventListener('click', si);
            modal.addEventListener('click', no);
        });
    }

    /** Envía un formulario por POST y recarga la página si sale bien. */
    function enviarFormulario(form, url, opciones) {
        opciones = opciones || {};
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const boton = form.querySelector('[type=submit]');
            if (boton) { boton.disabled = true; }
            const datos = new FormData(form);
            const r = await post(url, datos);
            if (boton) { boton.disabled = false; }
            if (r.exito) {
                if (opciones.alExito) { opciones.alExito(r); return; }
                aviso(r.mensaje || 'Operación realizada.');
                setTimeout(function () { window.location.reload(); }, 700);
            } else {
                mostrarError(form.closest('.modal-fondo') || form, r.mensaje || 'No se pudo completar la operación.');
                if (!form.closest('.modal-fondo')) { aviso(r.mensaje || 'No se pudo completar la operación.', 'error'); }
            }
        });
    }

    window.SIGSM = { post: post, aviso: aviso, abrirModal: abrirModal, cerrarModal: cerrarModal,
        confirmar: confirmar, mostrarError: mostrarError, enviarFormulario: enviarFormulario, csrf: csrf };
})();
