/* 2.0.8 — Asistente de primera instalación: navegación entre pasos y envío (el servidor valida todo). */
(function () {
    'use strict';
    const csrf = () => document.querySelector('meta[name="csrf-token"]').content;
    const URL_ENDPOINT = 'procesar-instalacion.php';
    const mensaje = document.getElementById('mensaje');
    function avisar(texto, ok) {
        mensaje.textContent = texto || '';
        mensaje.hidden = !texto;
        mensaje.className = 'inst-mensaje' + (ok ? ' ok' : '');
        if (texto) { mensaje.scrollIntoView({ block: 'nearest' }); }
    }
    async function enviar(datos) {
        datos.append('csrf', csrf());
        try {
            const r = await fetch(URL_ENDPOINT, { method: 'POST', body: datos, credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json' } });
            return await r.json();
        } catch (e) { return { exito: false, mensaje: 'No se pudo conectar con el servidor.' }; }
    }

    const formCodigo = document.getElementById('formCodigo');
    if (formCodigo) {
        formCodigo.addEventListener('submit', async function (e) {
            e.preventDefault();
            const codigo = formCodigo.codigo.value.trim();
            if (codigo.length < 10) { avisar('Ingrese el código completo.'); return; }
            const boton = formCodigo.querySelector('button'); boton.disabled = true;
            const d = new FormData(); d.append('accion', 'verificar_codigo'); d.append('codigo', codigo);
            const r = await enviar(d);
            boton.disabled = false;
            if (r.exito) { window.location.reload(); return; }
            avisar(r.mensaje);
            if (r.redirigir) { setTimeout(function () { window.location.href = r.redirigir; }, 1500); }
        });
        return;
    }

    const form = document.getElementById('formInstalacion');
    if (!form) { return; }
    const secciones = Array.from(form.querySelectorAll('[data-paso]'));
    const indicadores = Array.from(document.querySelectorAll('[data-indicador]'));
    let actual = 1;

    function validarPaso(n) {
        const v = (k) => (form.elements[k].value || '').trim();
        if (n === 2 && v('institucion_nombre').length < 3) { return 'Indique el nombre de la institución.'; }
        if (n === 3) {
            if (v('nombre').length < 2 || v('apellido').length < 2) { return 'Indique nombre y apellido.'; }
            if (!/^\d{7,8}$/.test(v('cedula').replace(/\D/g, ''))) { return 'La cédula debe tener 7 u 8 dígitos.'; }
            if (v('email') && !form.elements.email.checkValidity()) { return 'El correo electrónico no es válido.'; }
            const c = form.elements.contrasena.value, min = parseInt(form.elements.contrasena.getAttribute('minlength'), 10);
            const clases = [/[a-z]/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/].filter(function (x) { return x.test(c); }).length;
            if (c.length < min) { return 'La contraseña debe tener al menos ' + min + ' caracteres.'; }
            if (clases < 3) { return 'La contraseña debe combinar al menos 3 tipos: minúsculas, mayúsculas, números y símbolos.'; }
            if (c !== form.elements.repetir.value) { return 'La contraseña y su confirmación no coinciden.'; }
        }
        if (n === 4) {
            if (!v('categorias')) { return 'Indique al menos una categoría de documentos.'; }
            const malos = Array.from(form.querySelectorAll('.inst-parametros input')).filter(function (i) { return !i.checkValidity(); });
            if (malos.length) { malos[0].focus(); return 'Revise los parámetros: hay valores fuera de rango.'; }
        }
        return '';
    }
    function contar(k) { return form.elements[k].value.split(/\r?\n/).map(function (x) { return x.trim(); }).filter(Boolean).length; }
    function resumen() {
        const filas = [
            ['Institución', form.elements.institucion_nombre.value.trim()],
            ['Administrador', form.elements.nombre.value.trim() + ' ' + form.elements.apellido.value.trim()],
            ['Usuario (cédula)', form.elements.cedula.value.replace(/\D/g, '')],
            ['Correo', form.elements.email.value.trim() || '—'],
            ['Departamentos y áreas', contar('areas') + ' elemento(s)'],
            ['Categorías de documentos', contar('categorias') + ' elemento(s)'],
            ['Lugares institucionales', contar('lugares') + ' elemento(s)'],
        ];
        Array.from(form.querySelectorAll('.inst-parametros label')).forEach(function (l) {
            const campo = l.querySelector('input, select');
            filas.push([l.querySelector('span').textContent, campo.tagName === 'SELECT' ? campo.options[campo.selectedIndex].text : campo.value]);
        });
        const dl = document.getElementById('resumen'); dl.textContent = '';
        filas.forEach(function (f) { const dt = document.createElement('dt'); dt.textContent = f[0]; const dd = document.createElement('dd'); dd.textContent = f[1]; dl.append(dt, dd); });
    }
    function ir(n) {
        if (n > actual) {
            for (let p = actual; p < n; p++) { const e = validarPaso(p); if (e) { avisar(e); return; } }
        }
        avisar('');
        if (n === 5) { resumen(); }
        actual = n;
        secciones.forEach(function (s) { s.hidden = Number(s.dataset.paso) !== n; });
        indicadores.forEach(function (i) { const k = Number(i.dataset.indicador); i.classList.toggle('activo', k === n); i.classList.toggle('hecho', k < n); });
        const primero = form.querySelector('[data-paso="' + n + '"] input, [data-paso="' + n + '"] textarea, [data-paso="' + n + '"] button');
        if (primero) { primero.focus(); }
    }
    form.addEventListener('click', function (e) { const b = e.target.closest('[data-ir]'); if (b) { ir(Number(b.dataset.ir)); } });
    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (actual !== 5) { return; }
        const boton = document.getElementById('btnConfirmar'); boton.disabled = true;
        const d = new FormData(form); d.append('accion', 'finalizar');
        const r = await enviar(d);
        if (r.exito) {
            avisar(r.mensaje, true);
            setTimeout(function () { window.location.href = r.redirigir || '/index.php'; }, 2500);
            return;
        }
        boton.disabled = false;
        avisar(r.mensaje || 'No se pudo completar la instalación.');
        if (r.redirigir) { setTimeout(function () { window.location.href = r.redirigir; }, 2500); }
    });
})();
