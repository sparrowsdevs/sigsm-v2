<?php
/* Mi cuenta: datos propios, roles vigentes y cambio de contraseña. */
declare(strict_types=1);

require_once __DIR__ . '/../Autenticacion/AuthController.php';

$auth = new AuthController();
$auth->protegerVista();
$paginaActual = '';
$tituloPagina = 'Mi cuenta';
$usuario = (new UsuarioModelo())->buscarPorId($auth->idUsuario());
$minimo = Parametros::entero('seguridad.contrasena_min');

require __DIR__ . '/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Mi cuenta</h1>
        <p class="page-subtitle">Sus datos, sus roles vigentes y el cambio de contraseña.</p>
    </div>
</div>
<?php if (isset($_GET['cambio']) || !empty($_SESSION['debe_cambiar_contrasena'])): ?>
    <div class="alerta alerta-aviso"><span class="material-symbols-outlined">key</span><span>Por seguridad, defina una contraseña personal antes de continuar.</span></div>
<?php endif; ?>
<div class="form-grid">
    <section class="card col-main">
        <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">badge</span></div><h2 class="card-title">Datos y roles</h2></div>
        <dl class="lista-datos">
            <div><dt>Nombre</dt><dd><?= esc($usuario['nombre'] . ' ' . $usuario['apellido']) ?></dd></div>
            <div><dt>Cédula</dt><dd><?= esc($usuario['cedula']) ?></dd></div>
            <div><dt>Área</dt><dd><?= esc($usuario['area'] ?? 'Sin área asignada') ?></dd></div>
            <div><dt>Último acceso</dt><dd><?= $usuario['ultimo_acceso'] ? esc(date('d/m/Y H:i', strtotime($usuario['ultimo_acceso']))) : '—' ?></dd></div>
        </dl>
        <hr class="separador">
        <p class="form-label">Roles vigentes</p>
        <div class="chips">
            <?php foreach ($_SESSION['roles_vigentes'] ?? [] as $r): ?>
                <span class="badge badge-blue"><?= esc($r['nombre_rol'] . ($r['area'] ? ' · ' . $r['area'] : '') . ($r['vigente_hasta'] ? ' · hasta ' . date('d/m/Y', strtotime($r['vigente_hasta'])) : '')) ?></span>
            <?php endforeach; ?>
            <?php if (empty($_SESSION['roles_vigentes'])): ?><span class="texto-pequeno">Sin roles asignados.</span><?php endif; ?>
        </div>
    </section>
    <section class="card">
        <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">key</span></div><h2 class="card-title">Cambiar contraseña</h2></div>
        <form id="formClave" novalidate>
            <input type="hidden" name="accion" value="cambiar-contrasena">
            <div class="form-group"><label class="form-label" for="actual">Contraseña actual</label><input class="form-control" type="password" id="actual" name="actual" autocomplete="current-password" required></div>
            <div class="form-group"><label class="form-label" for="nueva">Nueva contraseña (mínimo <?= $minimo ?> caracteres)</label><input class="form-control" type="password" id="nueva" name="nueva" minlength="<?= $minimo ?>" autocomplete="new-password" required></div>
            <div class="form-group"><label class="form-label" for="repetir">Repetir nueva contraseña</label><input class="form-control" type="password" id="repetir" name="repetir" autocomplete="new-password" required></div>
            <p class="mensaje-error" hidden></p>
            <button class="btn btn-primary btn-full" type="submit">Guardar contraseña</button>
        </form>
    </section>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    SIGSM.enviarFormulario(document.getElementById('formClave'), '/Servicios%20Comunes/Autenticacion/procesar-cuenta.php', {
        alExito: function (r) { SIGSM.aviso(r.mensaje); setTimeout(function () { location.href = '/Servicios%20Comunes/Vista%20General/inicio.php'; }, 900); }
    });
});
</script>
<?php require __DIR__ . '/pie.php'; ?>
