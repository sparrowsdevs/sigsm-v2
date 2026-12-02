<?php
/*
 * Roles y permisos: matriz rol × permiso con alcance (propio / área / global).
 * Edición solo con admin.rol.gestionar; con admin.asignacion.gestionar se consulta (solo lectura).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';

$auth = new AuthController();
$auth->protegerVista(['admin.rol.gestionar', 'admin.asignacion.gestionar']);
$paginaActual = 'roles';
$tituloPagina = 'Roles y permisos';
$edita = Autorizacion::puede('admin.rol.gestionar');
$pdo = Conexion::obtenerConexion();

$roles = $pdo->query(
    "SELECT r.*, (SELECT COUNT(DISTINCT ur.id_usuario) FROM usuario_rol ur WHERE ur.id_rol = r.id_rol AND ur.fecha_revocacion IS NULL
                   AND ur.vigente_desde <= NOW() AND (ur.vigente_hasta IS NULL OR ur.vigente_hasta > NOW())) AS usuarios
       FROM rol r ORDER BY r.activo DESC, r.es_sistema DESC, r.nombre_rol"
)->fetchAll();
$permisos = $pdo->query('SELECT p.*, m.nombre AS modulo, m.orden FROM permiso p INNER JOIN modulo m ON m.id_modulo = p.id_modulo ORDER BY m.orden, p.codigo')->fetchAll();
$asignado = [];
foreach ($pdo->query('SELECT id_rol, id_permiso, alcance FROM rol_permiso') as $f) {
    $asignado[$f['id_rol']][$f['id_permiso']] = $f['alcance'];
}
$siglas = ['propio' => 'P', 'area' => 'A', 'global' => 'G'];

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Roles y permisos</h1>
        <p class="page-subtitle">Cada rol agrupa permisos atómicos. Un usuario puede tener varios roles; el acceso a cada módulo se deduce de sus permisos.</p>
    </div>
    <?php if ($edita): ?><div class="acciones-cabecera"><button class="btn btn-primary" type="button" data-abrir="modalRol"><span class="material-symbols-outlined">add</span> Nuevo rol</button></div><?php endif; ?>
</div>
<div class="alerta alerta-info"><span class="material-symbols-outlined">info</span>
    <span>Alcance: <span class="alc-propio">P</span> = solo lo propio · <span class="alc-area">A</span> = su área · <span class="alc-global">G</span> = todo. Si un rol se asigna «limitado a un área», sus permisos globales se reducen a esa área.<?= $edita ? ' Los cambios rigen desde el próximo movimiento de cada usuario afectado.' : ' Vista de consulta.' ?></span></div>

<section class="table-section" style="margin-bottom:24px">
    <div class="table-responsive matriz-contenedor" tabindex="0" role="region" aria-label="Matriz de roles y permisos (se desplaza en ambos sentidos)">
        <table class="matriz">
            <thead><tr><th class="celda-fija" scope="col">Permiso</th>
                <?php foreach ($roles as $r): ?><th scope="col" title="<?= esc($r['descripcion']) ?>" style="<?= $r['activo'] ? '' : 'opacity:.5' ?>"><?= esc($r['nombre_rol']) ?><br><span class="texto-pequeno"><?= (int) $r['usuarios'] ?> usuario(s)</span></th><?php endforeach; ?>
            </tr></thead>
            <tbody>
            <?php $modulo = null; foreach ($permisos as $p): if ($p['modulo'] !== $modulo): $modulo = $p['modulo']; ?>
                <?php /* 2.0.6: el nombre del módulo va en su propia celda fija; antes era una celda de todo el ancho
                         que, al desplazarse en horizontal, sacaba el texto de la vista */ ?>
                <tr class="grupo"><th class="celda-fija" scope="rowgroup"><?= esc($modulo) ?></th><td colspan="<?= count($roles) ?>"></td></tr>
            <?php endif; ?>
                <tr>
                    <th class="celda-fija" scope="row" title="<?= esc($p['descripcion']) ?>"><?= esc($p['nombre']) ?><br><span class="mono texto-pequeno"><?= esc($p['codigo']) ?></span></th>
                    <?php foreach ($roles as $r): $a = $asignado[$r['id_rol']][$p['id_permiso']] ?? ''; ?>
                        <td>
                            <?php if ($edita): ?>
                                <select data-rol="<?= (int) $r['id_rol'] ?>" data-permiso="<?= (int) $p['id_permiso'] ?>" aria-label="<?= esc($r['nombre_rol'] . ' — ' . $p['nombre']) ?>">
                                    <option value="">—</option>
                                    <?php if ($p['admite_alcance']): ?><option value="propio"<?= $a === 'propio' ? ' selected' : '' ?>>P</option><option value="area"<?= $a === 'area' ? ' selected' : '' ?>>A</option><?php endif; ?>
                                    <option value="global"<?= $a === 'global' ? ' selected' : '' ?>>G</option>
                                </select>
                            <?php elseif ($a !== ''): ?>
                                <span class="alc-<?= $a ?>"><?= $siglas[$a] ?></span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="table-section">
    <div class="table-toolbar"><h2 class="table-title">Roles</h2></div>
    <div class="table-responsive"><table class="data-table">
        <thead><tr><th>Rol</th><th>Código</th><th>Descripción</th><th>Usuarios</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($roles as $r): ?>
            <tr><td class="td-title"><?= esc($r['nombre_rol']) ?></td><td class="mono"><?= esc($r['codigo']) ?></td><td class="texto-pequeno"><?= esc($r['descripcion'] ?? '') ?></td><td><?= (int) $r['usuarios'] ?></td>
                <td><?php if ($edita && $r['codigo'] !== 'ADMIN_GENERAL'): ?>
                        <label class="casilla"><input type="checkbox" data-activar="<?= (int) $r['id_rol'] ?>"<?= $r['activo'] ? ' checked' : '' ?>> <?= $r['activo'] ? 'Activo' : 'Inactivo' ?></label>
                    <?php else: ?><?= $r['activo'] ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-gray">Inactivo</span>' ?><?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
</section>

<?php if ($edita): ?>
<div class="modal-fondo" id="modalRol" hidden>
    <div class="modal-caja" role="dialog" aria-modal="true" aria-labelledby="tituloRol">
        <div class="modal-cabecera"><h2 id="tituloRol">Nuevo rol</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formRol" novalidate>
            <input type="hidden" name="accion" value="crear">
            <div class="form-group"><label class="form-label" for="rCodigo">Código *</label><input class="form-control mono" id="rCodigo" name="codigo" maxlength="50" placeholder="COORD_ENLACE"></div>
            <div class="form-group"><label class="form-label" for="rNombre">Nombre *</label><input class="form-control" id="rNombre" name="nombre" maxlength="100"></div>
            <div class="form-group"><label class="form-label" for="rDesc">Descripción</label><input class="form-control" id="rDesc" name="descripcion" maxlength="255"></div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-primary" type="submit">Crear rol</button></div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const URL = '../Controlador/procesar-roles.php';
    document.querySelectorAll('select[data-rol]').forEach(function (s) {
        s.dataset.previo = s.value;
        s.addEventListener('change', async function () {
            const r = await SIGSM.post(URL, { accion: 'permiso', id_rol: s.dataset.rol, id_permiso: s.dataset.permiso, alcance: s.value });
            SIGSM.aviso(r.mensaje, r.exito ? 'exito' : 'error');
            if (r.exito) { s.dataset.previo = s.value; } else { s.value = s.dataset.previo; }
        });
    });
    document.querySelectorAll('[data-activar]').forEach(function (c) {
        c.addEventListener('change', async function () {
            const r = await SIGSM.post(URL, { accion: 'activar', id_rol: c.dataset.activar, activo: c.checked ? '1' : '0' });
            SIGSM.aviso(r.mensaje, r.exito ? 'exito' : 'error');
            if (r.exito) { setTimeout(function () { location.reload(); }, 700); } else { c.checked = !c.checked; }
        });
    });
    SIGSM.enviarFormulario(document.getElementById('formRol'), URL);
});
</script>
<?php endif; ?>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
