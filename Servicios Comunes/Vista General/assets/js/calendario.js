/*
 * Calendario en español (2.0.6, sin dependencias).
 * El selector nativo de <input type="date|datetime-local|month|week"> se muestra en el idioma del NAVEGADOR
 * (por ejemplo «December 2026» en un navegador en inglés), no en el de la página. Este componente:
 *  - convierte el campo original en oculto: conserva name, id, valor ISO, min y max, así que el servidor,
 *    sus validaciones y los scripts existentes no cambian (un setter mantiene sincronizado el texto visible);
 *  - agrega un campo de texto DD/MM/AAAA (o DD/MM/AAAA HH:MM, mes, semana) que se puede escribir;
 *  - abre un calendario en español, lunes primero, con meses y años seleccionables, respetando min y max;
 *  - en pantallas chicas se muestra como panel inferior, con botones táctiles de 40 px.
 * Emite «input» y «change» en el campo original, así los filtros en tiempo real y los formularios reaccionan.
 */
(function () {
    'use strict';

    const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    const MESES_C = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    const DIAS = ['lu', 'ma', 'mi', 'ju', 'vi', 'sá', 'do'];
    const DIAS_L = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
    const TIPOS = ['date', 'datetime-local', 'month', 'week'];
    const valorNativo = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    const pad = function (n) { return String(n).padStart(2, '0'); };

    /* ---------- fechas (siempre en hora local, sin zonas horarias) ---------- */
    function fecha(y, m, d) { return new Date(y, m - 1, d, 12); }
    function lunesDe(f) { const r = new Date(f); r.setDate(r.getDate() - ((r.getDay() + 6) % 7)); return r; }
    function semanaIso(f) {
        const t = new Date(f); t.setDate(t.getDate() + 3 - ((t.getDay() + 6) % 7));
        const ene4 = new Date(t.getFullYear(), 0, 4, 12);
        return { anio: t.getFullYear(), semana: 1 + Math.round(((t - ene4) / 864e5 - 3 + ((ene4.getDay() + 6) % 7)) / 7) };
    }
    function lunesDeSemana(anio, semana) {
        const ene4 = fecha(anio, 1, 4); const l = lunesDe(ene4); l.setDate(l.getDate() + (semana - 1) * 7); return l;
    }
    function aIsoDia(f) { return f.getFullYear() + '-' + pad(f.getMonth() + 1) + '-' + pad(f.getDate()); }

    /** Valor ISO → {f: Date (día), h, mi} según el tipo; null si no es válido. */
    function leerIso(tipo, v) {
        let m;
        if (!v) { return null; }
        if (tipo === 'date' && (m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v))) { return { f: fecha(+m[1], +m[2], +m[3]) }; }
        if (tipo === 'datetime-local' && (m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(v))) { return { f: fecha(+m[1], +m[2], +m[3]), h: +m[4], mi: +m[5] }; }
        if (tipo === 'month' && (m = /^(\d{4})-(\d{2})$/.exec(v))) { return { f: fecha(+m[1], +m[2], 1) }; }
        if (tipo === 'week' && (m = /^(\d{4})-W(\d{2})$/.exec(v))) { return { f: lunesDeSemana(+m[1], +m[2]) }; }
        return null;
    }
    function escribirIso(tipo, o) {
        const f = o.f;
        if (tipo === 'date') { return aIsoDia(f); }
        if (tipo === 'datetime-local') { return aIsoDia(f) + 'T' + pad(o.h) + ':' + pad(o.mi); }
        if (tipo === 'month') { return f.getFullYear() + '-' + pad(f.getMonth() + 1); }
        const s = semanaIso(f); return s.anio + '-W' + pad(s.semana);
    }
    function aTexto(tipo, o) {
        if (!o) { return ''; }
        const f = o.f; const dma = pad(f.getDate()) + '/' + pad(f.getMonth() + 1) + '/' + f.getFullYear();
        if (tipo === 'date') { return dma; }
        if (tipo === 'datetime-local') { return dma + ' ' + pad(o.h) + ':' + pad(o.mi); }
        if (tipo === 'month') { return MESES[f.getMonth()] + ' de ' + f.getFullYear(); }
        const s = semanaIso(f); const fin = new Date(f); fin.setDate(fin.getDate() + 6);
        return 'Semana ' + s.semana + ' de ' + s.anio + ' (' + pad(f.getDate()) + '/' + pad(f.getMonth() + 1) + ' al ' + pad(fin.getDate()) + '/' + pad(fin.getMonth() + 1) + ')';
    }
    /** Texto escrito por la persona → objeto; null si no se entiende o la fecha es imposible (31/02). */
    function deTexto(tipo, t) {
        t = t.trim().toLowerCase();
        let m;
        const valida = function (y, mo, d) { const f = fecha(y, mo, d); return f.getMonth() === mo - 1 && f.getDate() === d && y >= 1000 ? f : null; };
        if (tipo === 'date' || tipo === 'datetime-local') {
            m = /^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})(?:\s+(\d{1,2}):(\d{2}))?$/.exec(t);
            if (!m) { return null; }
            const f = valida(+m[3], +m[2], +m[1]); if (!f) { return null; }
            if (tipo === 'date') { return m[4] === undefined ? { f: f } : null; }
            const h = m[4] === undefined ? 9 : +m[4], mi = m[5] === undefined ? 0 : +m[5];
            return h < 24 && mi < 60 ? { f: f, h: h, mi: mi } : null;
        }
        if (tipo === 'month') {
            if ((m = /^(\d{1,2})[\/.\-](\d{4})$/.exec(t)) && +m[1] >= 1 && +m[1] <= 12) { return { f: fecha(+m[2], +m[1], 1) }; }
            if ((m = /^([a-zá-ú]+)\s+(?:de\s+)?(\d{4})$/.exec(t))) {
                const i = MESES.findIndex(function (n) { return n.startsWith(m[1].slice(0, 3)); });
                return i >= 0 ? { f: fecha(+m[2], i + 1, 1) } : null;
            }
            return null;
        }
        if ((m = /^(?:semana\s+)?(\d{1,2})(?:[\/.\-]|\s+de\s+|\s+)(\d{4})/.exec(t)) && +m[1] >= 1 && +m[1] <= 53) {
            const l = lunesDeSemana(+m[2], +m[1]); return semanaIso(l).semana === +m[1] ? { f: l } : null;
        }
        return null;
    }

    /* ---------- un campo ---------- */
    function mejorar(orig) {
        if (orig.dataset.calendario === 'listo') { return; }
        const tipo = orig.getAttribute('type');
        orig.dataset.calendario = 'listo';
        const textoId = (orig.id || ('cal' + Math.random().toString(36).slice(2))) + '-texto';
        const envoltura = document.createElement('div');
        envoltura.className = 'calendario-campo';
        const texto = document.createElement('input');
        texto.type = 'text';
        texto.id = textoId;
        texto.className = orig.className;
        texto.autocomplete = 'off';
        texto.setAttribute('data-calendario-texto', '');
        texto.placeholder = { 'date': 'dd/mm/aaaa', 'datetime-local': 'dd/mm/aaaa hh:mm', 'month': 'mm/aaaa', 'week': 'semana/aaaa' }[tipo];
        if (orig.getAttribute('aria-label')) { texto.setAttribute('aria-label', orig.getAttribute('aria-label')); }
        texto.setAttribute('aria-haspopup', 'dialog');
        if (orig.required) { texto.required = true; }
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'calendario-boton';
        boton.setAttribute('aria-label', 'Abrir calendario');
        boton.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">calendar_month</span>';
        orig.parentNode.insertBefore(envoltura, orig);
        envoltura.appendChild(texto);
        envoltura.appendChild(boton);
        envoltura.appendChild(orig);
        document.querySelectorAll('label[for="' + CSS.escape(orig.id) + '"]').forEach(function (l) { l.htmlFor = textoId; });
        orig.type = 'hidden';
        if (window.matchMedia('(pointer: coarse)').matches) { texto.readOnly = true; texto.inputMode = 'none'; }

        const pintar = function () {
            texto.value = aTexto(tipo, leerIso(tipo, valorNativo.get.call(orig)));
            texto.removeAttribute('aria-invalid');
            texto.disabled = orig.disabled;
            boton.disabled = orig.disabled;
        };
        Object.defineProperty(orig, 'value', {
            configurable: true,
            get: function () { return valorNativo.get.call(this); },
            set: function (v) { valorNativo.set.call(this, v); pintar(); }
        });
        new MutationObserver(pintar).observe(orig, { attributes: true, attributeFilter: ['disabled', 'min', 'max', 'value'] });
        if (orig.form) { orig.form.addEventListener('reset', function () { setTimeout(pintar, 0); }); }
        pintar();

        const limites = function () {
            return { min: leerIso(tipo, orig.getAttribute('min') || ''), max: leerIso(tipo, orig.getAttribute('max') || '') };
        };
        const asignar = function (o) {
            valorNativo.set.call(orig, o ? escribirIso(tipo, o) : '');
            pintar();
            orig.dispatchEvent(new Event('input', { bubbles: true }));
            orig.dispatchEvent(new Event('change', { bubbles: true }));
        };
        const confirmarTexto = function () {
            if (texto.readOnly) { return; }
            const t = texto.value.trim();
            if (t === '') { if (valorNativo.get.call(orig) !== '') { asignar(null); } return; }
            const o = deTexto(tipo, t);
            const lim = limites();
            const fueraDeRango = o && ((lim.min && o.f < lim.min.f) || (lim.max && o.f > lim.max.f));
            if (!o || fueraDeRango) {
                texto.setAttribute('aria-invalid', 'true');
                texto.title = !o ? 'Fecha no válida. Formato: ' + texto.placeholder
                    : 'Fuera del rango permitido (' + aTexto(tipo, lim.min) + ' a ' + aTexto(tipo, lim.max) + ')';
                return;
            }
            texto.title = '';
            if (escribirIso(tipo, o) !== valorNativo.get.call(orig)) { asignar(o); } else { pintar(); }
        };
        texto.addEventListener('change', confirmarTexto);
        texto.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); confirmarTexto(); }
            if (e.key === 'ArrowDown' && e.altKey) { e.preventDefault(); abrir(); }
        });
        const abrir = function () { if (!orig.disabled) { Calendario.abrir({ tipo: tipo, orig: orig, texto: texto, limites: limites, asignar: asignar }); } };
        boton.addEventListener('click', abrir);
        if (texto.readOnly) { texto.addEventListener('click', abrir); }
    }

    /* ---------- ventana del calendario (una sola para toda la página) ---------- */
    const Calendario = {
        caja: null, ctx: null, vista: null, foco: null,
        abrir: function (ctx) {
            this.ctx = ctx;
            const actual = leerIso(ctx.tipo, valorNativo.get.call(ctx.orig));
            const lim = ctx.limites();
            let base = actual ? actual.f : fecha(new Date().getFullYear(), new Date().getMonth() + 1, new Date().getDate());
            if (lim.min && base < lim.min.f) { base = lim.min.f; }
            if (lim.max && base > lim.max.f) { base = lim.max.f; }
            this.vista = new Date(base.getFullYear(), base.getMonth(), 1, 12);
            this.foco = new Date(base);
            this.marcado = false;
            this.hora = actual && actual.h !== undefined ? actual.h : 9;
            this.minuto = actual && actual.mi !== undefined ? actual.mi : 0;
            if (!this.caja) { this.crear(); }
            this.caja.hidden = false;
            this.pintar();
            this.ubicar();
            const elegido = this.caja.querySelector('[aria-selected="true"]') || this.caja.querySelector('.cal-celda:not([disabled])');
            if (elegido) { elegido.focus(); }
        },
        cerrar: function (devolverFoco) {
            if (!this.caja || this.caja.hidden) { return; }
            this.caja.hidden = true;
            if (devolverFoco && this.ctx) { this.ctx.texto.focus(); }
        },
        crear: function () {
            const c = document.createElement('div');
            c.className = 'calendario-ventana';
            c.setAttribute('role', 'dialog');
            c.setAttribute('aria-modal', 'false');
            c.setAttribute('aria-label', 'Calendario');
            c.hidden = true;
            document.body.appendChild(c);
            this.caja = c;
            const self = this;
            c.addEventListener('click', function (e) {
                const b = e.target.closest('button'); if (!b || b.disabled) { return; }
                const a = b.dataset.accion;
                if (a === 'prev' || a === 'next') {
                    const paso = self.ctx.tipo === 'month' ? 12 : 1;
                    self.vista.setMonth(self.vista.getMonth() + (a === 'prev' ? -paso : paso)); self.pintar(); return;
                }
                if (a === 'hoy') { self.elegir(new Date()); return; }
                if (a === 'borrar') { self.ctx.asignar(null); self.cerrar(true); return; }
                if (a === 'listo') { self.elegir(self.foco); return; }
                if (b.dataset.dia) {
                    const p = b.dataset.dia.split('-'), f = fecha(+p[0], +p[1], +p[2]);
                    // Fecha y hora: el día solo se marca; «Listo» confirma día y hora juntos
                    if (self.ctx.tipo === 'datetime-local') { self.foco = f; self.marcado = true; self.pintar(); const n = self.caja.querySelector('[data-dia="' + b.dataset.dia + '"]'); if (n) { n.focus(); } return; }
                    self.elegir(f);
                }
            });
            c.addEventListener('change', function (e) {
                if (e.target.dataset.cambio === 'mes') { self.vista.setMonth(+e.target.value); self.pintar(); }
                if (e.target.dataset.cambio === 'anio') { self.vista.setFullYear(+e.target.value); self.pintar(); }
                if (e.target.dataset.cambio === 'hora') { self.hora = +e.target.value; }
                if (e.target.dataset.cambio === 'minuto') { self.minuto = +e.target.value; }
            });
            c.addEventListener('keydown', function (e) {
                const b = e.target.closest('.cal-celda');
                if (e.key === 'Escape') { e.preventDefault(); self.cerrar(true); return; }
                if (!b || !b.dataset.dia) { return; }
                const salto = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: self.ctx.tipo === 'month' ? -3 : -7, ArrowDown: self.ctx.tipo === 'month' ? 3 : 7 }[e.key];
                if (salto === undefined) { return; }
                e.preventDefault();
                const p = b.dataset.dia.split('-'); const f = fecha(+p[0], +p[1], +p[2]);
                if (self.ctx.tipo === 'month') { f.setMonth(f.getMonth() + salto); } else { f.setDate(f.getDate() + salto); }
                self.foco = f; self.vista = new Date(f.getFullYear(), self.ctx.tipo === 'month' ? 0 : f.getMonth(), 1, 12); self.pintar();
                const n = self.caja.querySelector('[data-dia="' + aIsoDia(self.ctx.tipo === 'month' ? fecha(f.getFullYear(), f.getMonth() + 1, 1) : f) + '"]'); if (n) { n.focus(); }
            });
            document.addEventListener('mousedown', function (e) {
                if (!c.hidden && !c.contains(e.target) && !(self.ctx && self.ctx.texto.parentNode.contains(e.target))) { self.cerrar(false); }
            });
            window.addEventListener('resize', function () { if (!c.hidden) { self.ubicar(); } });
            window.addEventListener('scroll', function () { if (!c.hidden) { self.ubicar(); } }, true);
        },
        elegir: function (f) {
            const tipo = this.ctx.tipo, lim = this.ctx.limites();
            let o = { f: fecha(f.getFullYear(), f.getMonth() + 1, tipo === 'month' ? 1 : f.getDate()) };
            if (tipo === 'week') { o.f = lunesDe(o.f); }
            if (tipo === 'datetime-local') {
                o.h = this.hora; o.mi = this.minuto;
                // Respeta también la hora mínima/máxima del mismo día
                const iso = escribirIso(tipo, o), mn = this.ctx.orig.getAttribute('min'), mx = this.ctx.orig.getAttribute('max');
                if (mn && iso < mn.slice(0, 16)) { o = leerIso(tipo, mn); }
                if (mx && iso > mx.slice(0, 16)) { o = leerIso(tipo, mx); }
            }
            if ((lim.min && o.f < lim.min.f && tipo !== 'week') || (lim.max && o.f > lim.max.f)) { return; }
            this.ctx.asignar(o);
            this.cerrar(true);
        },
        fueraDeLimite: function (f, lim, tipo) {
            if (tipo === 'month') {
                const ym = f.getFullYear() * 12 + f.getMonth();
                return (lim.min && ym < lim.min.f.getFullYear() * 12 + lim.min.f.getMonth()) || (lim.max && ym > lim.max.f.getFullYear() * 12 + lim.max.f.getMonth());
            }
            if (tipo === 'week') {
                const fin = new Date(f); fin.setDate(fin.getDate() + 6);
                return (lim.min && fin < lim.min.f) || (lim.max && f > lim.max.f);
            }
            return (lim.min && aIsoDia(f) < aIsoDia(lim.min.f)) || (lim.max && aIsoDia(f) > aIsoDia(lim.max.f));
        },
        pintar: function () {
            const tipo = this.ctx.tipo, lim = this.ctx.limites(), v = this.vista;
            const actual = leerIso(tipo, valorNativo.get.call(this.ctx.orig));
            const hoy = aIsoDia(new Date());
            const anioMin = lim.min ? lim.min.f.getFullYear() : v.getFullYear() - 10;
            const anioMax = lim.max ? lim.max.f.getFullYear() : v.getFullYear() + 10;
            let h = '<div class="cal-cabecera"><button type="button" class="cal-nav" data-accion="prev" aria-label="' + (tipo === 'month' ? 'Año anterior' : 'Mes anterior') + '">‹</button>';
            if (tipo !== 'month') {
                h += '<select data-cambio="mes" aria-label="Mes">' + MESES.map(function (n, i) { return '<option value="' + i + '"' + (i === v.getMonth() ? ' selected' : '') + '>' + n.charAt(0).toUpperCase() + n.slice(1) + '</option>'; }).join('') + '</select>';
            }
            h += '<select data-cambio="anio" aria-label="Año">';
            for (let y = Math.min(anioMin, v.getFullYear()); y <= Math.max(anioMax, v.getFullYear()); y++) { h += '<option' + (y === v.getFullYear() ? ' selected' : '') + '>' + y + '</option>'; }
            h += '</select><button type="button" class="cal-nav" data-accion="next" aria-label="' + (tipo === 'month' ? 'Año siguiente' : 'Mes siguiente') + '">›</button></div>';
            if (tipo === 'month') {
                h += '<div class="cal-meses" role="grid">';
                for (let i = 0; i < 12; i++) {
                    const f = fecha(v.getFullYear(), i + 1, 1);
                    const sel = actual && actual.f.getFullYear() === f.getFullYear() && actual.f.getMonth() === i;
                    h += '<button type="button" class="cal-celda" data-dia="' + aIsoDia(f) + '"' + (this.fueraDeLimite(f, lim, tipo) ? ' disabled' : '') + (sel ? ' aria-selected="true"' : '') + ' aria-label="' + MESES[i] + ' de ' + f.getFullYear() + '">' + MESES_C[i] + '</button>';
                }
                h += '</div>';
            } else {
                h += '<table class="cal-mes' + (tipo === 'week' ? ' cal-semanas' : '') + '" role="grid"><thead><tr>' + (tipo === 'week' ? '<th abbr="semana">Sem</th>' : '') + DIAS.map(function (d, i) { return '<th abbr="' + DIAS_L[i] + '">' + d + '</th>'; }).join('') + '</tr></thead><tbody>';
                const inicio = lunesDe(fecha(v.getFullYear(), v.getMonth() + 1, 1));
                for (let s = 0; s < 6; s++) {
                    const lunes = new Date(inicio); lunes.setDate(lunes.getDate() + s * 7);
                    const semSel = tipo === 'week' && actual && aIsoDia(actual.f) === aIsoDia(lunes);
                    h += '<tr' + (semSel ? ' class="cal-semana-elegida"' : '') + '>' + (tipo === 'week' ? '<td class="cal-num-semana">' + semanaIso(lunes).semana + '</td>' : '');
                    for (let d = 0; d < 7; d++) {
                        const f = new Date(lunes); f.setDate(f.getDate() + d);
                        const iso = aIsoDia(f);
                        const sel = tipo === 'datetime-local' ? (this.marcado || actual) && aIsoDia(this.foco) === iso : tipo !== 'week' && actual && aIsoDia(actual.f) === iso;
                        const fuera = this.fueraDeLimite(tipo === 'week' ? lunes : f, lim, tipo);
                        h += '<td><button type="button" class="cal-celda' + (f.getMonth() !== v.getMonth() ? ' cal-otro-mes' : '') + (iso === hoy ? ' cal-hoy' : '') + '" data-dia="' + iso + '"' + (fuera ? ' disabled' : '') + (sel || semSel ? ' aria-selected="true"' : '')
                            + ' aria-label="' + DIAS_L[d] + ' ' + f.getDate() + ' de ' + MESES[f.getMonth()] + ' de ' + f.getFullYear() + (tipo === 'week' ? ', semana ' + semanaIso(lunes).semana : '') + '">' + f.getDate() + '</button></td>';
                    }
                    h += '</tr>';
                }
                h += '</tbody></table>';
            }
            if (tipo === 'datetime-local') {
                let mins = []; for (let m = 0; m < 60; m += 5) { mins.push(m); }
                if (mins.indexOf(this.minuto) < 0) { mins.push(this.minuto); mins.sort(function (a, b) { return a - b; }); }
                h += '<div class="cal-hora"><label>Hora <select data-cambio="hora" aria-label="Hora">';
                for (let i = 0; i < 24; i++) { h += '<option value="' + i + '"' + (i === this.hora ? ' selected' : '') + '>' + pad(i) + '</option>'; }
                h += '</select></label><span aria-hidden="true">:</span><select data-cambio="minuto" aria-label="Minutos">' + mins.map(function (m) { return '<option value="' + m + '"' + (m === this.minuto ? ' selected' : '') + '>' + pad(m) + '</option>'; }, this).join('') + '</select></div>';
            }
            h += '<div class="cal-pie"><button type="button" data-accion="hoy"' + (this.fueraDeLimite(new Date(), lim, tipo === 'week' ? 'date' : tipo) ? ' disabled' : '') + '>' + ({ 'month': 'Este mes', 'week': 'Esta semana' }[tipo] || 'Hoy') + '</button>';
            if (!this.ctx.orig.required) { h += '<button type="button" data-accion="borrar">Borrar</button>'; }
            if (tipo === 'datetime-local') { h += '<button type="button" class="cal-listo" data-accion="listo">Listo</button>'; }
            h += '</div>';
            this.caja.innerHTML = h;
            this.caja.setAttribute('aria-label', 'Calendario: ' + (tipo === 'month' ? 'elija un mes' : tipo === 'week' ? 'elija una semana' : 'elija una fecha'));
        },
        ubicar: function () {
            const c = this.caja;
            if (window.innerWidth < 560) { c.classList.add('cal-panel'); c.style.left = c.style.top = ''; return; }
            c.classList.remove('cal-panel');
            const r = this.ctx.texto.parentNode.getBoundingClientRect();
            const alto = c.offsetHeight, ancho = c.offsetWidth;
            let top = r.bottom + 4;
            if (top + alto > window.innerHeight - 8 && r.top - alto - 4 > 8) { top = r.top - alto - 4; }
            c.style.top = Math.max(8, top) + 'px';
            c.style.left = Math.max(8, Math.min(r.left, window.innerWidth - ancho - 8)) + 'px';
        }
    };

    function iniciar(raiz) {
        (raiz || document).querySelectorAll(TIPOS.map(function (t) { return 'input[type="' + t + '"]'; }).join(',')).forEach(mejorar);
    }
    iniciar();
    // Formularios que se reemplazan al filtrar en tiempo real («Limpiar filtros») o se crean después
    document.addEventListener('sigsm:actualizado', function () { iniciar(); });
    window.SIGSMCalendario = { iniciar: iniciar, _deTexto: deTexto, _aTexto: aTexto, _leerIso: leerIso };
})();
