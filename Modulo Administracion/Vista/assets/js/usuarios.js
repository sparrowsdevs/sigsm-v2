/* Usuarios y roles: alta/edición, suspensión y asignaciones (los datos llegan por JSON y se insertan con textContent). */
(function () {
    'use strict';
    const URL = '../Controlador/procesar-usuarios.php';
    const cfg = window.SIGSM_USUARIOS || {};

    function datosFila(b) { return JSON.parse(b.closest('tr').dataset.usuario); }

    function abrirUsuario(u) {
        const f = document.getElementById('formUsuario');
        f.reset();
        document.getElementById('uAccion').value = u ? 'actualizar' : 'crear';
        document.getElementById('uId').value = u ? u.id : '';
        document.getElementById('tituloUsuario').textContent = u ? 'Editar ' + u.apellido + ', ' + u.nombre : 'Nuevo usuario';
        document.querySelector('.grupo-cedula').classList.toggle('campo-oculto', !!u);
        document.getElementById('uClaveEtiqueta').textContent = u ? 'Restablecer contraseña (opcional)' : 'Contraseña inicial *';
        document.getElementById('uClaveAyuda').textContent = 'Mínimo ' + cfg.minClave + ' caracteres. El usuario deberá cambiarla en su próximo ingreso.';
        if (u) {
            document.getElementById('uNombre').value = u.nombre;
            document.getElementById('uApellido').value = u.apellido;
            document.getElementById('uEmail').value = u.email || '';
            document.getElementById('uAreaSel').value = u.id_area;
        }
        SIGSM.abrirModal('modalUsuario');
    }

    function celda(texto) {
        const td = document.createElement('td');
        td.textContent = texto == null || texto === '' ? '—' : texto;
        return td;
    }

    async function cargarRoles(u) {
        document.getElementById('tituloRoles').textContent = 'Roles de ' + u.apellido + ', ' + u.nombre;
        const cuerpo = document.getElementById('cuerpoAsignaciones');
        cuerpo.innerHTML = '';
        const otorgar = document.getElementById('formOtorgar');
        const avisoPropio = document.querySelector('.grupo-propio');
        if (otorgar) {
            document.getElementById('otUsuario').value = u.id;
            otorgar.hidden = !!u.propio;
            if (avisoPropio) { avisoPropio.hidden = !u.propio; }
        }
        SIGSM.abrirModal('modalRoles');
        const r = await SIGSM.post(URL, { accion: 'detalle', id_usuario: u.id });
        if (!r.exito) { SIGSM.aviso(r.mensaje, 'error'); return; }
        r.asignaciones.forEach(function (a) {
            const tr = document.createElement('tr');
            tr.appendChild(celda(a.nombre_rol));
            tr.appendChild(celda(a.area || 'Sin límite'));
            tr.appendChild(celda((a.vigente_desde || '').slice(0, 16) + (a.vigente_hasta ? ' → ' + a.vigente_hasta.slice(0, 16) : ' → sin vencimiento')));
            tr.appendChild(celda(a.situacion));
            tr.appendChild(celda((a.otorgado_por || '—') + (a.revocado_por ? ' / revocó ' + a.revocado_por : '') + (a.motivo ? ' · ' + a.motivo : '')));
            const acc = document.createElement('td');
            if (cfg.puedeAsignar && !u.propio && (a.situacion === 'vigente' || a.situacion === 'futura')) {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'btn btn-outline-sm';
                b.textContent = 'Revocar';
                b.addEventListener('click', async function () {
                    const motivo = window.prompt('Motivo de la revocación de «' + a.nombre_rol + '»:');
                    if (!motivo) { return; }
                    const res = await SIGSM.post(URL, { accion: 'revocar', id_asignacion: a.id_asignacion, motivo: motivo });
                    SIGSM.aviso(res.mensaje, res.exito ? 'exito' : 'error');
                    if (res.exito) { cargarRoles(u); }
                });
                acc.appendChild(b);
            }
            tr.appendChild(acc);
            cuerpo.appendChild(tr);
        });
        if (r.asignaciones.length === 0) {
            const tr = document.createElement('tr');
            const td = celda('Sin asignaciones.');
            td.colSpan = 6;
            tr.appendChild(td);
            cuerpo.appendChild(tr);
        }
    }

    document.addEventListener('click', function (e) {
        const b = e.target.closest('[data-accion]');
        if (!b) { return; }
        const u = datosFila(b);
        switch (b.dataset.accion) {
            case 'editar': abrirUsuario(u); break;
            case 'roles': cargarRoles(u); break;
            case 'suspender':
            case 'reactivar': {
                const susp = b.dataset.accion === 'suspender';
                document.getElementById('euAccion').value = b.dataset.accion;
                document.getElementById('euId').value = u.id;
                document.getElementById('tituloEstadoUsuario').textContent = (susp ? 'Suspender a ' : 'Reactivar a ') + u.apellido + ', ' + u.nombre;
                document.getElementById('euResumen').textContent = susp ? 'La sesión abierta del usuario se cerrará en su próximo movimiento.' : 'El usuario podrá volver a ingresar.';
                document.getElementById('euMotivo').value = '';
                const boton = document.getElementById('euBoton');
                boton.textContent = susp ? 'Suspender' : 'Reactivar';
                boton.className = 'btn ' + (susp ? 'btn-peligro' : 'btn-primary');
                SIGSM.abrirModal('modalEstadoUsuario');
                break;
            }
        }
    });

    const nuevo = document.getElementById('btnNuevoUsuario');
    if (nuevo) { nuevo.addEventListener('click', function () { abrirUsuario(null); }); }
    SIGSM.enviarFormulario(document.getElementById('formUsuario'), URL);
    SIGSM.enviarFormulario(document.getElementById('formEstadoUsuario'), URL);
    const otorgar = document.getElementById('formOtorgar');
    if (otorgar) {
        SIGSM.enviarFormulario(otorgar, URL, {
            alExito: function (r) {
                SIGSM.aviso(r.mensaje);
                const id = document.getElementById('otUsuario').value;
                otorgar.reset();
                document.getElementById('otUsuario').value = id;
                const fila = document.querySelector('tr[data-usuario*=\'"id":' + id + ',\']');
                if (fila) { cargarRoles(JSON.parse(fila.dataset.usuario)); }
            }
        });
    }
})();
