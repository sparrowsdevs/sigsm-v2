<?php
/*
 * 2.0.8 — Asistente de primera instalación institucional.
 * Solo existe mientras la instalación está «pendiente» (base preparada con database/instalacion.php).
 * Paso 1 exige el código de instalación de un solo uso; los pasos 2 a 5 se muestran solo después.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Autenticacion/AuthController.php';
require_once __DIR__ . '/EstadoInstalacion.php';

$auth = new AuthController(); // inicia la sesión con cookie segura
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; font-src 'self'; script-src 'self'; img-src 'self' data:; frame-ancestors 'none'");

if (!EstadoInstalacion::pendiente()) {
    header('Location: /index.php');
    exit;
}
$verificada = EstadoInstalacion::sesionVerificada();
$bloqueo = EstadoInstalacion::minutosBloqueo();
$minClave = max(12, Parametros::entero('seguridad.contrasena_min'));

$categorias = [];
$areas = [];
$lugares = [];
$params = [];
if ($verificada) {
    $pdo = Conexion::obtenerConexion();
    $categorias = $pdo->query('SELECT nombre_categoria FROM categoria WHERE activo = 1 ORDER BY nombre_categoria')->fetchAll(PDO::FETCH_COLUMN);
    $areas = $pdo->query('SELECT nombre FROM area WHERE activo = 1 ORDER BY nombre')->fetchAll(PDO::FETCH_COLUMN);
    $lugares = $pdo->query('SELECT nombre FROM ubicacion WHERE es_institucional = 1 AND activo = 1 ORDER BY nombre')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['seguridad.contrasena_min', 'seguridad.login_max_intentos', 'seguridad.login_bloqueo_min', 'seguridad.sesion_inactividad_min',
              'encuestas.umbral_minimo', 'traslados.duracion_estimada_min', 'traslados.exigir_acompanante'] as $c) {
        $params[$c] = Parametros::texto($c);
    }
}
$rotulos = [
    'seguridad.contrasena_min' => ['Largo mínimo de contraseña (usuarios)', 8, 64],
    'seguridad.login_max_intentos' => ['Intentos fallidos antes del bloqueo', 3, 20],
    'seguridad.login_bloqueo_min' => ['Minutos de bloqueo temporal', 1, 1440],
    'seguridad.sesion_inactividad_min' => ['Minutos de inactividad para cerrar la sesión', 5, 480],
    'encuestas.umbral_minimo' => ['Respuestas mínimas para mostrar estadísticas (anonimato)', 1, 50],
    'traslados.duracion_estimada_min' => ['Duración estimada de un traslado (minutos)', 15, 1440],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="<?= esc(Csrf::token()) ?>">
    <title>Configuración inicial - S.I.G.S.M.</title>
    <link rel="stylesheet" href="/assets/fuentes/fuentes.css?v=2.0.8">
    <link rel="stylesheet" href="assets/instalacion.css?v=2.0.8">
</head>
<body>
<main class="inst">
    <header class="inst-cabecera">
        <img src="/img/sparrows-devs.png" alt="Sparrows Devs" class="inst-logo">
        <div>
            <h1>Configuración de una nueva instalación</h1>
            <p>S.I.G.S.M. — Sistema Informático de Gestión de Servicios Médicos</p>
        </div>
    </header>

    <ol class="inst-pasos" aria-label="Pasos">
        <li data-indicador="1" class="activo">Bienvenida</li>
        <li data-indicador="2">Institución</li>
        <li data-indicador="3">Administrador</li>
        <li data-indicador="4">Configuración</li>
        <li data-indicador="5">Confirmar</li>
    </ol>

    <p class="inst-mensaje" id="mensaje" role="alert" hidden></p>

<?php if (!$verificada): ?>
    <section class="inst-tarjeta" data-paso="1">
        <h2><span class="material-symbols-outlined">waving_hand</span> Bienvenida</h2>
        <p>Está configurando una <strong>nueva instalación institucional</strong> de S.I.G.S.M. En los próximos pasos
           indicará los datos de la institución, creará la cuenta del administrador principal y revisará la configuración inicial.</p>
        <p>Para continuar ingrese el <strong>código de instalación</strong>. Lo generó el instalador en el equipo donde se instaló
           el sistema (archivo <code>CODIGO_INSTALACION.txt</code> de la carpeta de instalación). Es de un solo uso.</p>
        <form id="formCodigo" class="inst-form" autocomplete="off" novalidate>
            <label for="codigo">Código de instalación</label>
            <input id="codigo" name="codigo" required maxlength="40" placeholder="XXXXX-XXXXX-XXXXX-XXXXX" autocapitalize="characters" spellcheck="false"<?= $bloqueo > 0 ? ' disabled' : '' ?>>
            <?php if ($bloqueo > 0): ?><p class="inst-aviso">Demasiados intentos fallidos. Espere <?= (int) $bloqueo ?> minuto(s) y recargue la página.</p><?php endif; ?>
            <div class="inst-acciones"><button class="btn-principal" type="submit"<?= $bloqueo > 0 ? ' disabled' : '' ?>>Verificar y continuar <span class="material-symbols-outlined">arrow_forward</span></button></div>
        </form>
    </section>
<?php else: ?>
    <form id="formInstalacion" class="inst-form" autocomplete="off" novalidate>
        <section class="inst-tarjeta" data-paso="1">
            <h2><span class="material-symbols-outlined">verified</span> Código verificado</h2>
            <p>El código de instalación es correcto. Complete los pasos siguientes; nada se guarda hasta que confirme en el último paso.</p>
            <div class="inst-acciones"><button class="btn-principal" type="button" data-ir="2">Comenzar <span class="material-symbols-outlined">arrow_forward</span></button></div>
        </section>

        <section class="inst-tarjeta" data-paso="2" hidden>
            <h2><span class="material-symbols-outlined">apartment</span> Datos de la institución</h2>
            <label for="institucion_nombre">Nombre de la institución *</label>
            <input id="institucion_nombre" name="institucion_nombre" required minlength="3" maxlength="150" placeholder="Ej.: Hospital de Clínicas «Dr. Manuel Quintela»">
            <p class="inst-ayuda">Se muestra en la pantalla de inicio, en el menú, en las páginas públicas de documentos y en los códigos QR. Se puede cambiar después en Administración › Catálogos y configuración.</p>
            <div class="inst-acciones"><button class="btn-secundario" type="button" data-ir="1">Atrás</button><button class="btn-principal" type="button" data-ir="3">Siguiente</button></div>
        </section>

        <section class="inst-tarjeta" data-paso="3" hidden>
            <h2><span class="material-symbols-outlined">admin_panel_settings</span> Administrador principal</h2>
            <div class="inst-grilla">
                <div><label for="nombre">Nombre *</label><input id="nombre" name="nombre" required maxlength="100" autocomplete="given-name"></div>
                <div><label for="apellido">Apellido *</label><input id="apellido" name="apellido" required maxlength="100" autocomplete="family-name"></div>
                <div><label for="cedula">Identificador de usuario (cédula) *</label><input id="cedula" name="cedula" required inputmode="numeric" maxlength="11" placeholder="Sin puntos ni guion">
                    <p class="inst-ayuda">Es con lo que inicia sesión: 7 u 8 dígitos.</p></div>
                <div><label for="email">Correo electrónico (opcional)</label><input id="email" name="email" type="email" maxlength="150" autocomplete="email"></div>
                <div><label for="contrasena">Contraseña *</label><input id="contrasena" name="contrasena" type="password" required minlength="<?= (int) $minClave ?>" autocomplete="new-password"></div>
                <div><label for="repetir">Confirmar contraseña *</label><input id="repetir" name="repetir" type="password" required autocomplete="new-password"></div>
            </div>
            <p class="inst-ayuda">Al menos <?= (int) $minClave ?> caracteres y 3 de estos tipos: minúsculas, mayúsculas, números y símbolos. No puede contener la cédula ni el nombre. Se guarda cifrada (hash bcrypt); nadie puede leerla.</p>
            <div class="inst-acciones"><button class="btn-secundario" type="button" data-ir="2">Atrás</button><button class="btn-principal" type="button" data-ir="4">Siguiente</button></div>
        </section>

        <section class="inst-tarjeta" data-paso="4" hidden>
            <h2><span class="material-symbols-outlined">tune</span> Configuración inicial</h2>
            <p class="inst-ayuda">Un elemento por línea. Todo se puede modificar después en Administración › Catálogos y configuración.</p>
            <label for="areas">Departamentos y áreas (servicios que solicitan traslados y agrupan usuarios)</label>
            <textarea id="areas" name="areas" rows="5" placeholder="Ej.: Emergencia&#10;Cirugía&#10;Internación"><?= esc(implode("\n", $areas)) ?></textarea>
            <label for="categorias">Servicios y especialidades (categorías de documentos) *</label>
            <textarea id="categorias" name="categorias" rows="8"><?= esc(implode("\n", $categorias)) ?></textarea>
            <p class="inst-ayuda">La lista trae las categorías sugeridas. Las que quite quedan inactivas (no se borran).</p>
            <label for="lugares">Lugares institucionales (origen y destino de traslados)</label>
            <textarea id="lugares" name="lugares" rows="4" placeholder="Ej.: Emergencia - planta baja&#10;Laboratorio central"><?= esc(implode("\n", $lugares)) ?></textarea>
            <fieldset class="inst-parametros"><legend>Parámetros generales</legend>
                <?php foreach ($rotulos as $c => [$rotulo, $min, $max]): ?>
                    <label><span><?= esc($rotulo) ?></span>
                        <input type="number" name="param[<?= esc($c) ?>]" min="<?= $min ?>" max="<?= $max ?>" value="<?= esc($params[$c] ?? '') ?>" required></label>
                <?php endforeach; ?>
                <label><span>Exigir acompañante en cada traslado</span>
                    <select name="param[traslados.exigir_acompanante]"><option value="1"<?= ($params['traslados.exigir_acompanante'] ?? '1') === '1' ? ' selected' : '' ?>>Sí</option><option value="0"<?= ($params['traslados.exigir_acompanante'] ?? '1') === '0' ? ' selected' : '' ?>>No</option></select></label>
            </fieldset>
            <div class="inst-acciones"><button class="btn-secundario" type="button" data-ir="3">Atrás</button><button class="btn-principal" type="button" data-ir="5">Revisar</button></div>
        </section>

        <section class="inst-tarjeta" data-paso="5" hidden>
            <h2><span class="material-symbols-outlined">fact_check</span> Resumen y confirmación</h2>
            <dl class="inst-resumen" id="resumen"></dl>
            <p class="inst-aviso">Al confirmar se crea el administrador principal y la instalación queda inicializada: este asistente deja de estar disponible y el código de instalación deja de funcionar.</p>
            <div class="inst-acciones"><button class="btn-secundario" type="button" data-ir="4">Atrás</button><button class="btn-principal" type="submit" id="btnConfirmar">Confirmar e inicializar</button></div>
        </section>
    </form>
<?php endif; ?>
</main>
<script src="assets/instalacion.js?v=2.0.8"></script>
</body>
</html>
