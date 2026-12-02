<?php
/* Catálogos y configuración: todo lo que el Hospital puede ajustar sin modificar código. */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/Catalogos.php';

$auth = new AuthController();
$auth->protegerVista('admin.catalogo.gestionar');
$paginaActual = 'catalogos';
$tituloPagina = 'Catálogos y configuración';
$pdo = Conexion::obtenerConexion();
$defs = Catalogos::definiciones();
$pestanas = array_keys($defs) + [];
$actual = (string) ($_GET['c'] ?? 'area');
$actual = isset($defs[$actual]) || in_array($actual, ['configuracion', 'modulos'], true) ? $actual : 'area';

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Catálogos y configuración</h1>
        <p class="page-subtitle">Valores que el Hospital administra sin modificar el sistema. Los registros no se borran: se desactivan.</p>
    </div>
</div>
<nav class="pestanas" aria-label="Catálogos">
    <?php foreach ($defs as $clave => $d): ?><a class="<?= $actual === $clave ? 'activa' : '' ?>" href="?c=<?= $clave ?>"><?= esc($d['titulo']) ?></a><?php endforeach; ?>
    <a class="<?= $actual === 'configuracion' ? 'activa' : '' ?>" href="?c=configuracion">Parámetros</a>
    <a class="<?= $actual === 'modulos' ? 'activa' : '' ?>" href="?c=modulos">Módulos</a>
</nav>

<?php if (isset($defs[$actual])):
    $def = $defs[$actual];
    $filas = $pdo->query("SELECT * FROM {$def['tabla']}" . (isset($def['filtro']) ? " WHERE {$def['filtro']}" : '') . " ORDER BY {$def['activo']} DESC, {$def['orden']}")->fetchAll(); ?>
    <div class="alerta alerta-info"><span class="material-symbols-outlined">info</span><span><?= esc($def['ayuda']) ?></span></div>
    <section class="table-section">
        <div class="table-toolbar"><h2 class="table-title"><?= esc($def['titulo']) ?></h2><div class="table-actions"><button class="btn btn-primary" type="button" id="btnNuevo"><span class="material-symbols-outlined">add</span> Agregar</button></div></div>
        <div class="table-responsive"><table class="data-table">
            <thead><tr><?php foreach ($def['campos'] as [$col, $et]): ?><th><?= esc($et) ?></th><?php endforeach; ?><th>Activo</th><th class="text-right">Editar</th></tr></thead>
            <tbody>
            <?php foreach ($filas as $f): ?>
                <tr class="<?= $f[$def['activo']] ? '' : 'row-completed' ?>">
                    <?php foreach ($def['campos'] as [$col, $et, $tipo, $op]): ?>
                        <td><?php
                            $v = $f[$col];
                            echo match ($tipo) {
                                'bool' => $v ? '✔' : '—',
                                'enum' => esc($op['opciones'][$v] ?? $v),
                                'fecha' => $v ? esc(date('d/m/Y', strtotime($v))) : '—',
                                default => $v === null || $v === '' ? '—' : esc($v),
                            }; ?></td>
                    <?php endforeach; ?>
                    <td><label class="casilla"><input type="checkbox" data-activar="<?= (int) $f[$def['id']] ?>"<?= $f[$def['activo']] ? ' checked' : '' ?>></label></td>
                    <td class="text-right"><button class="icon-btn-small" type="button" data-editar="<?= esc(json_encode($f, JSON_UNESCAPED_UNICODE)) ?>" title="Editar"><span class="material-symbols-outlined">edit</span></button></td>
                </tr>
            <?php endforeach; ?>
            </tbody></table></div>
    </section>
    <div class="modal-fondo" id="modalCatalogo" hidden>
        <div class="modal-caja" role="dialog" aria-modal="true" aria-labelledby="tituloCatalogo">
            <div class="modal-cabecera"><h2 id="tituloCatalogo"><?= esc($def['titulo']) ?></h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
            <form id="formCatalogo" novalidate>
                <input type="hidden" name="accion" value="guardar"><input type="hidden" name="catalogo" value="<?= esc($actual) ?>"><input type="hidden" name="id" id="catId">
                <div class="input-grid">
                <?php foreach ($def['campos'] as [$col, $et, $tipo, $op]): $idc = 'c_' . $col; ?>
                    <div class="form-group">
                        <?php if ($tipo === 'bool'): ?>
                            <label class="casilla"><input type="checkbox" id="<?= $idc ?>" name="<?= $col ?>" value="1"> <?= esc($et) ?></label>
                        <?php else: ?>
                            <label class="form-label" for="<?= $idc ?>"><?= esc($et) ?><?= !empty($op['req']) ? ' *' : '' ?></label>
                            <?php if ($tipo === 'enum'): ?>
                                <select class="form-control" id="<?= $idc ?>" name="<?= $col ?>"><?php foreach ($op['opciones'] as $k => $t): ?><option value="<?= esc($k) ?>"><?= esc($t) ?></option><?php endforeach; ?></select>
                            <?php else: ?>
                                <input class="form-control" id="<?= $idc ?>" name="<?= $col ?>" type="<?= $tipo === 'entero' ? 'number' : ($tipo === 'fecha' ? 'date' : 'text') ?>"<?= $tipo === 'fecha' ? ' min="' . Fechas::inicioSistema()->format('Y-m-d') . '" max="' . Fechas::maximoCalendario()->format('Y-m-d') . '"' : '' ?><?= isset($op['max']) && $tipo === 'texto' ? ' maxlength="' . (int) $op['max'] . '"' : '' ?>>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                </div>
                <p class="mensaje-error" hidden></p>
                <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-primary" type="submit">Guardar</button></div>
            </form>
        </div>
    </div>
<?php elseif ($actual === 'configuracion'):
    $cfg = $pdo->query("SELECT c.*, CONCAT(u.nombre, ' ', u.apellido) AS por FROM configuracion c LEFT JOIN usuario u ON u.id_usuario = c.actualizado_por ORDER BY clave")->fetchAll(); ?>
    <section class="table-section">
        <div class="table-responsive"><table class="data-table">
            <thead><tr><th>Parámetro</th><th>Descripción</th><th>Valor</th><th>Última modificación</th></tr></thead>
            <tbody>
            <?php foreach ($cfg as $c): ?>
                <tr><td class="mono"><?= esc($c['clave']) ?></td><td class="texto-pequeno"><?= esc($c['descripcion']) ?></td>
                    <td><form class="form-config" style="display:flex;gap:8px"><input type="hidden" name="accion" value="configuracion"><input type="hidden" name="clave" value="<?= esc($c['clave']) ?>">
                        <?php if ($c['tipo'] === 'booleano'): ?><select class="form-control" name="valor"><option value="1"<?= $c['valor'] === '1' ? ' selected' : '' ?>>Sí</option><option value="0"<?= $c['valor'] === '0' ? ' selected' : '' ?>>No</option></select>
                        <?php else: ?><input class="form-control" name="valor" value="<?= esc($c['valor']) ?>" style="max-width:120px"><?php endif; ?>
                        <button class="btn btn-outline-sm" type="submit">Guardar</button></form></td>
                    <td class="texto-pequeno"><?= $c['fecha_actualizacion'] ? esc(date('d/m/Y H:i', strtotime($c['fecha_actualizacion'])) . ' · ' . $c['por']) : 'Valor inicial' ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
    </section>
<?php else:
    $modulos = $pdo->query('SELECT * FROM modulo ORDER BY orden')->fetchAll(); ?>
    <div class="alerta alerta-aviso"><span class="material-symbols-outlined">warning</span><span>Deshabilitar un módulo lo oculta y bloquea para TODOS los usuarios, sin importar sus roles.</span></div>
    <section class="table-section"><div class="table-responsive"><table class="data-table">
        <thead><tr><th>Módulo</th><th>Código</th><th>Habilitado</th></tr></thead>
        <tbody><?php foreach ($modulos as $m): ?>
            <tr><td class="td-title"><?= esc($m['nombre']) ?></td><td class="mono"><?= esc($m['codigo']) ?></td>
                <td><?php if ($m['codigo'] === 'admin'): ?><span class="badge badge-success">Siempre</span><?php else: ?><label class="casilla"><input type="checkbox" data-modulo="<?= (int) $m['id_modulo'] ?>"<?= $m['activo'] ? ' checked' : '' ?>> <?= $m['activo'] ? 'Habilitado' : 'Deshabilitado' ?></label><?php endif; ?></td></tr>
        <?php endforeach; ?></tbody></table></div></section>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const URL = '../Controlador/procesar-catalogos.php';
    const form = document.getElementById('formCatalogo');
    function abrir(d) {
        form.reset();
        document.getElementById('catId').value = d ? d[<?= json_encode($defs[$actual]['id'] ?? '') ?>] : '';
        if (d) {
            form.querySelectorAll('[name]').forEach(function (c) {
                if (!(c.name in d) || ['accion', 'catalogo', 'id'].indexOf(c.name) !== -1) { return; }
                if (c.type === 'checkbox') { c.checked = String(d[c.name]) === '1'; } else { c.value = d[c.name] == null ? '' : d[c.name]; }
            });
        }
        SIGSM.abrirModal('modalCatalogo');
    }
    const nuevo = document.getElementById('btnNuevo');
    if (nuevo) { nuevo.addEventListener('click', function () { abrir(null); }); }
    document.querySelectorAll('[data-editar]').forEach(function (b) { b.addEventListener('click', function () { abrir(JSON.parse(b.dataset.editar)); }); });
    if (form) { SIGSM.enviarFormulario(form, URL); }
    document.querySelectorAll('[data-activar]').forEach(function (c) {
        c.addEventListener('change', async function () {
            const r = await SIGSM.post(URL, { accion: 'activar', catalogo: <?= json_encode($actual) ?>, id: c.dataset.activar, activo: c.checked ? '1' : '0' });
            SIGSM.aviso(r.mensaje, r.exito ? 'exito' : 'error');
            if (r.exito) { setTimeout(function () { location.reload(); }, 600); } else { c.checked = !c.checked; }
        });
    });
    document.querySelectorAll('.form-config').forEach(function (f) { SIGSM.enviarFormulario(f, URL); });
    document.querySelectorAll('[data-modulo]').forEach(function (c) {
        c.addEventListener('change', async function () {
            const r = await SIGSM.post(URL, { accion: 'modulo', id_modulo: c.dataset.modulo, activo: c.checked ? '1' : '0' });
            SIGSM.aviso(r.mensaje, r.exito ? 'exito' : 'error');
            if (r.exito) { setTimeout(function () { location.reload(); }, 700); } else { c.checked = !c.checked; }
        });
    });
});
</script>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
