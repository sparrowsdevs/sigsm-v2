<?php
/*
 * Usuarios y roles: búsqueda y paginación en el servidor (pensado para ~3.000 usuarios),
 * alcance por área (p. ej. jefatura de enfermería), alta/edición, suspensión con motivo
 * y asignación de roles con área y vigencia (delegación temporal).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';

$auth = new AuthController();
$auth->protegerVista('admin.usuario.ver');
$paginaActual = 'usuarios';
$tituloPagina = 'Usuarios y roles';
$scriptsExtra = ['/Modulo%20Administracion/Vista/assets/js/usuarios.js'];

$modelo = new UsuarioModelo();
$areas = $modelo->listarAreas();
$roles = $modelo->obtenerRolesDisponibles();
$busqueda = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
$idArea = (int) ($_GET['area'] ?? 0);
$idArea = in_array($idArea, array_map('intval', array_column($areas, 'id_area')), true) ? $idArea : null;
$estado = in_array($_GET['estado'] ?? '', ['activo', 'suspendido'], true) ? $_GET['estado'] : null;
$pagina = max(1, (int) ($_GET['p'] ?? 1));
$p = [];
$cond = Autorizacion::condicionAlcance('admin.usuario.ver', 'u.id_usuario', 'u.id_area', $p);
$resultado = $modelo->listar($cond, $p, $busqueda, $idArea, $estado, $pagina);
$paginas = max(1, (int) ceil($resultado['total'] / 25));
$puede = [
    'gestionar' => Autorizacion::puede('admin.usuario.gestionar'),
    'bloquear' => Autorizacion::puede('admin.usuario.bloquear'),
    'asignar' => Autorizacion::puede('admin.asignacion.gestionar'),
];
$minClave = Parametros::entero('seguridad.contrasena_min');
$enlace = static fn (int $n): string => '?' . http_build_query(array_filter(['q' => $busqueda, 'area' => $idArea, 'estado' => $estado, 'p' => $n]));

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Usuarios y roles</h1>
        <p class="page-subtitle"><?= Autorizacion::alcance('admin.usuario.ver') === 'global' ? 'Todos los usuarios del sistema.' : 'Usuarios de su área.' ?> Los cambios de roles rigen desde el próximo movimiento del usuario.</p>
    </div>
    <?php if ($puede['gestionar']): ?><div class="acciones-cabecera"><button class="btn btn-primary" type="button" id="btnNuevoUsuario"><span class="material-symbols-outlined">person_add</span> Nuevo usuario</button></div><?php endif; ?>
</div>

<section class="table-section">
    <form class="filtros-linea" method="get" id="filtrosUsuarios" data-filtro-vivo="resultadosUsuarios" role="search">
        <div class="form-group ancho"><label class="form-label" for="uQ">Buscar</label><input class="form-control" type="search" id="uQ" name="q" value="<?= esc($busqueda) ?>" placeholder="Cédula, nombre, apellido o email" autocomplete="off"></div>
        <div class="form-group"><label class="form-label" for="uArea">Área</label>
            <select class="form-control" id="uArea" name="area"><option value="">Todas</option><?php foreach ($areas as $a): ?><option value="<?= (int) $a['id_area'] ?>"<?= $idArea === (int) $a['id_area'] ? ' selected' : '' ?>><?= esc($a['nombre']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label class="form-label" for="uEstado">Estado</label>
            <select class="form-control" id="uEstado" name="estado"><option value="">Todos</option><option value="activo"<?= $estado === 'activo' ? ' selected' : '' ?>>Activos</option><option value="suspendido"<?= $estado === 'suspendido' ? ' selected' : '' ?>>Suspendidos</option></select></div>
        <div class="form-group acciones-filtro"><button class="btn btn-primary solo-sin-js" type="submit">Buscar</button><a class="btn btn-outline-sm" href="usuarios.php" data-limpiar-filtros="filtrosUsuarios">Limpiar filtros</a></div>
    </form>
    <div id="resultadosUsuarios">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Usuario</th><th>Cédula</th><th>Área</th><th>Roles vigentes</th><th>Último acceso</th><th>Estado</th><th class="text-right">Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($resultado['filas'] as $u): $propio = (int) $u['id_usuario'] === $auth->idUsuario(); ?>
                <tr data-usuario='<?= esc(json_encode(['id' => (int) $u['id_usuario'], 'nombre' => $u['nombre'], 'apellido' => $u['apellido'], 'email' => $u['email'], 'id_area' => $u['id_area'] === null ? '' : (int) $u['id_area'], 'cedula' => $u['cedula'], 'propio' => $propio], JSON_UNESCAPED_UNICODE)) ?>'>
                    <td class="td-title"><?= esc($u['apellido'] . ', ' . $u['nombre']) ?><?= $propio ? ' <span class="badge badge-outline">Usted</span>' : '' ?><p class="td-subtitle"><?= esc($u['email'] ?? '') ?></p></td>
                    <td><?= esc($u['cedula']) ?></td>
                    <td><?= esc($u['area'] ?? '—') ?></td>
                    <td class="texto-pequeno" style="max-width:320px"><?= esc($u['roles'] ?? 'Sin roles') ?></td>
                    <td><?= $u['ultimo_acceso'] ? esc(date('d/m/Y H:i', strtotime($u['ultimo_acceso']))) : '—' ?></td>
                    <td><?= $u['activo'] ? '<span class="badge badge-success"><span class="dot bg-success"></span>Activo</span>' : '<span class="badge badge-error"><span class="dot bg-error"></span>Suspendido</span>' ?>
                        <?php if ($u['bloqueado_hasta'] && strtotime($u['bloqueado_hasta']) > time()): ?><p class="td-subtitle">Bloqueo temporal por intentos</p><?php endif; ?></td>
                    <td class="text-right acciones-fila">
                        <?php if ($puede['asignar'] || $propio): ?><button class="icon-btn-small" type="button" data-accion="roles" title="Roles y asignaciones"><span class="material-symbols-outlined">admin_panel_settings</span></button><?php endif; ?>
                        <?php if ($puede['gestionar']): ?><button class="icon-btn-small" type="button" data-accion="editar" title="Editar datos"><span class="material-symbols-outlined">edit</span></button><?php endif; ?>
                        <?php if ($puede['bloquear'] && !$propio): ?>
                            <?php if ($u['activo']): ?><button class="icon-btn-small icon-btn-peligro" type="button" data-accion="suspender" title="Suspender"><span class="material-symbols-outlined">block</span></button>
                            <?php else: ?><button class="icon-btn-small" type="button" data-accion="reactivar" title="Reactivar"><span class="material-symbols-outlined">restore</span></button><?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($resultado['filas'] === []): ?><tr><td class="tabla-vacia" colspan="7"><span class="material-symbols-outlined">group_off</span><p>No hay usuarios que coincidan.</p></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="table-footer">
        <p class="text-muted text-sm"><?= $resultado['total'] ?> usuario(s)</p>
        <div class="paginacion-servidor">
            <?php if ($pagina > 1): ?><a href="<?= esc($enlace($pagina - 1)) ?>">Anterior</a><?php endif; ?>
            <span class="actual"><?= $pagina ?> / <?= $paginas ?></span>
            <?php if ($pagina < $paginas): ?><a href="<?= esc($enlace($pagina + 1)) ?>">Siguiente</a><?php endif; ?>
        </div>
    </div>
    </div>
</section>

<div class="modal-fondo" id="modalUsuario" hidden>
    <div class="modal-caja" role="dialog" aria-modal="true" aria-labelledby="tituloUsuario">
        <div class="modal-cabecera"><h2 id="tituloUsuario">Usuario</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formUsuario" novalidate>
            <input type="hidden" name="accion" id="uAccion"><input type="hidden" name="id_usuario" id="uId">
            <div class="input-grid">
                <div class="form-group grupo-cedula"><label class="form-label" for="uCedula">Cédula *</label><input class="form-control" id="uCedula" name="cedula" inputmode="numeric" maxlength="8"></div>
                <div class="form-group"><label class="form-label" for="uAreaSel">Área</label><select class="form-control" id="uAreaSel" name="id_area"><option value="">Sin área</option><?php foreach ($areas as $a): ?><option value="<?= (int) $a['id_area'] ?>"><?= esc($a['nombre']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label class="form-label" for="uNombre">Nombre *</label><input class="form-control" id="uNombre" name="nombre" maxlength="100"></div>
                <div class="form-group"><label class="form-label" for="uApellido">Apellido *</label><input class="form-control" id="uApellido" name="apellido" maxlength="100"></div>
                <div class="form-group"><label class="form-label" for="uEmail">Email</label><input class="form-control" id="uEmail" name="email" type="email" maxlength="150"></div>
                <div class="form-group"><label class="form-label" for="uClave" id="uClaveEtiqueta">Contraseña</label><input class="form-control" id="uClave" name="contrasena" type="password" autocomplete="new-password" minlength="<?= $minClave ?>"><p class="ayuda-campo" id="uClaveAyuda"></p></div>
            </div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-primary" type="submit">Guardar</button></div>
        </form>
    </div>
</div>

<div class="modal-fondo" id="modalEstadoUsuario" hidden>
    <div class="modal-caja modal-chica" role="dialog" aria-modal="true" aria-labelledby="tituloEstadoUsuario">
        <div class="modal-cabecera"><h2 id="tituloEstadoUsuario">Estado</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formEstadoUsuario" novalidate>
            <input type="hidden" name="accion" id="euAccion"><input type="hidden" name="id_usuario" id="euId">
            <p class="modal-resumen" id="euResumen"></p>
            <div class="form-group"><label class="form-label" for="euMotivo">Motivo</label><textarea class="form-control" id="euMotivo" name="motivo" maxlength="255"></textarea></div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-primary" type="submit" id="euBoton">Confirmar</button></div>
        </form>
    </div>
</div>

<div class="modal-fondo" id="modalRoles" hidden>
    <div class="modal-caja modal-ancha" role="dialog" aria-modal="true" aria-labelledby="tituloRoles">
        <div class="modal-cabecera"><h2 id="tituloRoles">Roles</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <div class="table-responsive"><table class="data-table"><thead><tr><th>Rol</th><th>Área</th><th>Vigencia</th><th>Situación</th><th>Otorgado / revocado</th><th></th></tr></thead><tbody id="cuerpoAsignaciones"></tbody></table></div>
        <?php if ($puede['asignar']): ?>
        <form id="formOtorgar" novalidate class="grupo-otorgar">
            <hr class="separador"><p class="form-label">Otorgar rol</p>
            <input type="hidden" name="accion" value="otorgar"><input type="hidden" name="id_usuario" id="otUsuario">
            <div class="input-grid tres">
                <div class="form-group"><label class="form-label" for="otRol">Rol *</label><select class="form-control" id="otRol" name="id_rol"><option value="">Seleccione…</option><?php foreach ($roles as $r): ?><option value="<?= (int) $r['id_rol'] ?>" title="<?= esc($r['descripcion']) ?>"><?= esc($r['nombre_rol']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label class="form-label" for="otArea">Limitar al área</label><select class="form-control" id="otArea" name="id_area"><option value="">Sin límite de área</option><?php foreach ($areas as $a): ?><option value="<?= (int) $a['id_area'] ?>"><?= esc($a['nombre']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label class="form-label" for="otHasta">Vigente hasta (delegación)</label><input class="form-control" type="datetime-local" id="otHasta" name="vigente_hasta" <?= Fechas::atributosHora(new DateTimeImmutable(), Fechas::maximoCalendario()) ?>></div>
                <div class="form-group span-3"><label class="form-label" for="otMotivo">Motivo</label><input class="form-control" id="otMotivo" name="motivo" maxlength="255" placeholder="Ej.: cobertura de licencia, nueva función…"></div>
            </div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-primary" type="submit">Otorgar rol</button></div>
        </form>
        <p class="texto-pequeno grupo-propio" hidden>No puede modificar sus propias asignaciones: debe hacerlo otro administrador.</p>
        <?php endif; ?>
    </div>
</div>
<script>window.SIGSM_USUARIOS = { minClave: <?= $minClave ?>, puedeAsignar: <?= $puede['asignar'] ? 'true' : 'false' ?> };</script>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
