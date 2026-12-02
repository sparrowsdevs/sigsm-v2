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

    /*
     * Filtros en tiempo real (mejora progresiva, 2.0.5).
     * <form id="…" data-filtro-vivo="idResultados [idOtro…]">: al cambiar un campo se pide la MISMA
     * página con los filtros (GET: el servidor valida, aplica el alcance RBAC y pagina en SQL) y se
     * reemplazan solo los bloques indicados. Los enlaces de paginación dentro de esos bloques
     * también se resuelven sin recargar ni mover la pantalla. [data-limpiar-filtros] vuelve al
     * listado completo. Sin JavaScript, el formulario funciona con su botón (clase solo-sin-js).
     */
    const filtrosVivos = new WeakMap();

    function urlFiltros(form) {
        const url = new URL(form.getAttribute('action') || window.location.href, window.location.href);
        const params = new URLSearchParams();
        new FormData(form).forEach(function (valor, clave) {
            if (String(valor).trim() !== '') { params.append(clave, valor); }
        });
        url.search = params.toString();
        url.hash = '';
        return url.toString();
    }

    async function cargarFiltros(form, url, conFormulario) {
        const estado = filtrosVivos.get(form) || {};
        if (estado.control) { estado.control.abort(); }
        estado.control = new AbortController();
        filtrosVivos.set(form, estado);
        const ids = form.dataset.filtroVivo.split(/\s+/).filter(Boolean);
        ids.forEach(function (id) { const el = document.getElementById(id); if (el) { el.setAttribute('aria-busy', 'true'); } });
        let html;
        try {
            const r = await fetch(url, { credentials: 'same-origin', signal: estado.control.signal, headers: { 'X-Requested-With': 'fetch' } });
            if (!r.ok || r.redirected) { throw new Error('respuesta ' + r.status); }
            html = await r.text();
        } catch (e) {
            if (e.name === 'AbortError') { return; }
            window.location.href = url;   // sesión vencida u otro error: navegación normal
            return;
        }
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const reemplazos = conFormulario && form.id ? ids.concat(form.id) : ids;
        for (const id of reemplazos) {
            if (!document.getElementById(id) || !doc.getElementById(id)) { window.location.href = url; return; }
        }
        reemplazos.forEach(function (id) { document.getElementById(id).replaceWith(document.adoptNode(doc.getElementById(id))); });
        const vigente = conFormulario && form.id ? document.getElementById(form.id) : form;
        iniciarFormularioVivo(vigente);
        const subtitulo = document.querySelector('.page-subtitle[data-filtro-subtitulo]');
        const nuevoSubtitulo = doc.querySelector('.page-subtitle[data-filtro-subtitulo]');
        if (subtitulo && nuevoSubtitulo) { subtitulo.textContent = nuevoSubtitulo.textContent; }
        window.history.replaceState(null, '', url);
        document.dispatchEvent(new CustomEvent('sigsm:actualizado', { detail: { ids: ids } }));
    }

    function iniciarFormularioVivo(form) {
        form.classList.add('filtro-vivo');
        form.querySelectorAll('.solo-sin-js').forEach(function (b) { b.hidden = true; });
    }

    function formularioDe(el) { return el && el.closest ? el.closest('form[data-filtro-vivo]') : null; }
    // El texto visible del calendario (calendario.js) no filtra al tipear: filtra el campo oculto al confirmar la fecha
    const esTexto = function (el) { return el.matches('input[type=text], input[type=search], input:not([type]), input[type=number]') && !el.hasAttribute('data-calendario-texto'); };

    document.addEventListener('input', function (e) {
        const form = formularioDe(e.target);
        if (!form || !esTexto(e.target)) { return; }
        const estado = filtrosVivos.get(form) || {};
        clearTimeout(estado.espera);
        estado.espera = setTimeout(function () { cargarFiltros(form, urlFiltros(form)); }, 350);
        filtrosVivos.set(form, estado);
    });
    document.addEventListener('change', function (e) {
        const form = formularioDe(e.target);
        if (!form || esTexto(e.target)) { return; }
        cargarFiltros(form, urlFiltros(form));
    });
    document.addEventListener('submit', function (e) {
        const form = formularioDe(e.target);
        if (!form) { return; }
        e.preventDefault();
        cargarFiltros(form, urlFiltros(form));
    });
    document.addEventListener('click', function (e) {
        const limpiar = e.target.closest('[data-limpiar-filtros]');
        if (limpiar) {
            const form = document.getElementById(limpiar.dataset.limpiarFiltros);
            if (form) { e.preventDefault(); cargarFiltros(form, limpiar.href, true); }
            return;
        }
        const enlace = e.target.closest('.paginacion-servidor a[href]');
        if (!enlace || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
        const form = Array.from(document.querySelectorAll('form[data-filtro-vivo]')).find(function (f) {
            return f.dataset.filtroVivo.split(/\s+/).some(function (id) { const b = document.getElementById(id); return b && b.contains(enlace); });
        });
        if (form) { e.preventDefault(); cargarFiltros(form, enlace.href); }
    });
    document.querySelectorAll('form[data-filtro-vivo]').forEach(iniciarFormularioVivo);

    /*
     * Detalle en ventana (2.0.5): <a href="seguimiento.php?id=…" data-detalle-modal> abre la misma
     * pantalla de seguimiento (mismos permisos del servidor) dentro de una ventana, sin salir de la lista.
     */
    let ultimoDetalle = null;
    document.addEventListener('click', function (e) {
        const enlace = e.target.closest('a[data-detalle-modal]');
        if (!enlace || e.ctrlKey || e.metaKey || e.shiftKey) { return; }
        e.preventDefault();
        cargarDetalle(enlace.href, enlace.dataset.titulo || 'Detalle', true);
    });
    async function cargarDetalle(href, titulo, abrir) {
        ultimoDetalle = { href: href, titulo: titulo };
        let modal = document.getElementById('modalDetalle');
        if (!modal) {
            modal = document.createElement('div');
            modal.className = 'modal-fondo';
            modal.id = 'modalDetalle';
            modal.hidden = true;
            modal.innerHTML = '<div class="modal-caja modal-detalle" role="dialog" aria-modal="true" aria-labelledby="tituloDetalle">'
                + '<div class="modal-cabecera"><h2 id="tituloDetalle">Detalle</h2>'
                + '<div class="acciones-cabecera"><a class="btn btn-outline-sm" id="detalleCompleto" href="#">Abrir en pantalla completa</a>'
                + '<button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div></div>'
                + '<div class="modal-detalle-cuerpo" id="detalleCuerpo" tabindex="-1"></div></div>';
            document.body.appendChild(modal);
        }
        const cuerpo = modal.querySelector('#detalleCuerpo');
        if (abrir) { cuerpo.innerHTML = '<p class="texto-pequeno">Cargando…</p>'; }
        modal.querySelector('#detalleCompleto').href = href;
        modal.querySelector('#tituloDetalle').textContent = titulo;
        if (abrir) { abrirModal('modalDetalle'); }
        try {
            const r = await fetch(href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
            if (r.redirected) { throw new Error('sesión'); }
            const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
            const contenido = doc.getElementById('contenido');
            if (!contenido) { throw new Error('sin contenido'); }
            contenido.querySelectorAll('script, .page-header .btn').forEach(function (n) { n.remove(); });
            cuerpo.replaceChildren.apply(cuerpo, Array.from(contenido.childNodes).map(function (n) { return document.adoptNode(n); }));
            // Componentes que se inician sobre contenido nuevo (p. ej. calendario en español del formulario de edición)
            document.dispatchEvent(new CustomEvent('sigsm:actualizado', { detail: { ids: ['detalleCuerpo'] } }));
            if (abrir) { cuerpo.focus(); }
        } catch (err) {
            window.location.href = href;
        }
    }

    window.SIGSM = { post: post, aviso: aviso, abrirModal: abrirModal, cerrarModal: cerrarModal,
        confirmar: confirmar, mostrarError: mostrarError, enviarFormulario: enviarFormulario, csrf: csrf,
        /** Vuelve a cargar los resultados de un formulario de filtros en vivo con la URL actual. */
        recargarFiltros: function (form) { return cargarFiltros(form, window.location.href); },
        /** Vuelve a cargar la ventana de detalle abierta (después de guardar cambios en ella). */
        recargarDetalle: function () { return ultimoDetalle ? cargarDetalle(ultimoDetalle.href, ultimoDetalle.titulo, false) : null; } };
})();
