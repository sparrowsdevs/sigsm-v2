/*
 * 2.0.7 — «Mostrar QR» de cada documento. Usa qrcode.js (incluida en el proyecto, sin internet).
 * Botones: [data-qr-documento data-url="https://…/documento.php?d=<token>" data-titulo="…"].
 * La URL la arma el servidor (dominio público configurado); el navegador solo la dibuja.
 */
(function () {
    'use strict';
    const modal = document.getElementById('modalQrDocumento');
    if (!modal || typeof qrcode !== 'function') { return; }
    const lienzo = document.getElementById('qrdocLienzo');
    let actual = null, origen = null;

    function crearQr(url) { const qr = qrcode(0, 'M'); qr.addData(url); qr.make(); return qr; }

    function abrir(boton) {
        origen = boton;
        actual = { url: boton.dataset.url, titulo: boton.dataset.titulo || 'documento' };
        document.getElementById('qrdocDocumento').textContent = actual.titulo;
        lienzo.innerHTML = crearQr(actual.url).createSvgTag({ cellSize: 6, margin: 2, scalable: true });
        document.getElementById('qrdocAbrir').href = actual.url;
        const host = new URL(actual.url).hostname;
        const aviso = document.getElementById('qrdocAviso');
        aviso.hidden = !['localhost', '127.0.0.1', '::1', '[::1]'].includes(host);
        aviso.textContent = 'Atención: el código apunta a ' + host + ', una dirección local que los teléfonos de los pacientes no pueden abrir. Configure SIGSM_URL_BASE con el dominio público.';
        modal.hidden = false;
        document.getElementById('qrdocDescargar').focus();
    }
    function cerrar() { modal.hidden = true; if (origen) { origen.focus(); } }

    /** PNG: QR nítido (10 px por módulo, margen de 4) con el título del documento debajo. */
    function descargar() {
        const qr = crearQr(actual.url), n = qr.getModuleCount(), celda = 10, margen = 4 * celda, lado = n * celda + 2 * margen;
        const c = document.createElement('canvas'), ctx = c.getContext('2d');
        ctx.font = '600 18px "Open Sans", Arial, sans-serif';
        const lineas = [], palabras = actual.titulo.split(/\s+/); let linea = '';
        palabras.forEach(function (p) { const prueba = linea ? linea + ' ' + p : p; if (ctx.measureText(prueba).width > lado - 40 && linea) { lineas.push(linea); linea = p; } else { linea = prueba; } });
        if (linea) { lineas.push(linea); }
        c.width = lado; c.height = lado + 20 + lineas.length * 24 + 34;
        ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, c.width, c.height);
        ctx.fillStyle = '#000000';
        for (let f = 0; f < n; f++) { for (let k = 0; k < n; k++) { if (qr.isDark(f, k)) { ctx.fillRect(margen + k * celda, margen + f * celda, celda, celda); } } }
        ctx.font = '600 18px "Open Sans", Arial, sans-serif'; ctx.textAlign = 'center'; ctx.fillStyle = '#002d5b';
        lineas.forEach(function (l, i) { ctx.fillText(l, lado / 2, lado + 14 + i * 24); });
        ctx.font = '14px "Open Sans", Arial, sans-serif'; ctx.fillStyle = '#44474e';
        ctx.fillText((modal.dataset.institucion || 'S.I.G.S.M.') + ' · Escanee para ver el documento', lado / 2, lado + 14 + lineas.length * 24 + 10);
        const a = document.createElement('a');
        a.href = c.toDataURL('image/png');
        a.download = 'QR - ' + actual.titulo.replace(/[\\/:*?"<>|]+/g, ' ').trim().slice(0, 80) + '.png';
        document.body.appendChild(a); a.click(); a.remove();
    }

    document.addEventListener('click', function (e) {
        const b = e.target.closest('[data-qr-documento]');
        if (b) { e.preventDefault(); abrir(b); return; }
        if (e.target.closest('[data-qrdoc-cerrar]') || e.target === modal) { cerrar(); }
    });
    document.getElementById('qrdocDescargar').addEventListener('click', descargar);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) { cerrar(); } });

    // Tras cargar un documento: se muestra su QR (la URL la devolvió el servidor al guardarlo)
    const nuevo = sessionStorage.getItem('sigsm-qr-nuevo');
    if (nuevo) {
        sessionStorage.removeItem('sigsm-qr-nuevo');
        const b = Array.from(document.querySelectorAll('[data-qr-documento]')).find(function (x) { return x.dataset.url === nuevo; });
        if (b) { abrir(b); }
    }
})();
