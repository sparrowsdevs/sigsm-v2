<?php
/**
 * Inicio de sesión. Si ya hay una sesión válida se redirige al Inicio (o a la
 * página que el usuario intentaba abrir, si es una ruta interna segura).
 */
require_once __DIR__ . '/Servicios Comunes/Autenticacion/AuthController.php';

$auth = new AuthController();

// 2.0.8: instalación limpia sin configurar → asistente de primera instalación
require_once __DIR__ . '/Servicios Comunes/Instalacion/EstadoInstalacion.php';
if (EstadoInstalacion::pendiente()) {
    header('Location: /Servicios%20Comunes/Instalacion/asistente.php');
    exit;
}
$volver = Http::rutaInternaSegura(is_string($_GET['volver'] ?? null) ? $_GET['volver'] : null);

if ($auth->sesionActiva()) {
    header('Location: ' . ($volver ?? '/Servicios%20Comunes/Vista%20General/inicio.php'));
    exit;
}
$avisoLogin = $_SESSION['aviso_login'] ?? null;
unset($_SESSION['aviso_login']);
$usuariosPrueba = SIGSM_ENTORNO === 'prueba' && is_file(__DIR__ . '/database/datos-prueba/usuarios-prueba.php')
    ? require __DIR__ . '/database/datos-prueba/usuarios-prueba.php'
    : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>Inicio de Sesión - <?= htmlspecialchars(Parametros::institucion(), ENT_QUOTES, 'UTF-8') ?></title>
    
    <link rel="stylesheet" href="/assets/fuentes/fuentes.css?v=2.0.8">
    
    <link rel="stylesheet" href="assets/css/inicio-sesion.css">
</head>
<body>

    <div class="contenedor-fondo">
        <div class="imagen-fondo" aria-hidden="true"></div>
    </div>

    <main class="contenido-principal">
        <div class="tarjeta-login">
            <div class="barra-acento"></div>
            
            <div class="cuerpo-tarjeta">
                <div class="encabezado-tarjeta">
                    <img alt="<?= htmlspecialchars(Parametros::institucion(), ENT_QUOTES, 'UTF-8') ?>" class="logo-marca" src="./img/logosigsm.png">
                    <h1 class="titulo-login">Inicio de Sesión</h1>
                    <p class="subtitulo">Sistema de Gestión de Servicios Médicos</p>
                </div>

                <form class="formulario-login" id="formularioLogin">

                    <div class="mensaje-error" id="mensajeError" role="alert"<?= $avisoLogin ? '' : ' style="display: none;"' ?>><?= $avisoLogin ? htmlspecialchars($avisoLogin, ENT_QUOTES, 'UTF-8') : '' ?></div>
                    <input type="hidden" name="volver" value="<?= htmlspecialchars((string) $volver, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="grupo-formulario">
                        <label class="etiqueta-formulario" for="cedula">Cédula de Identidad</label>
                        <div class="contenedor-input">
                            <span class="material-symbols-outlined icono-input">person</span>
                            <input class="control-formulario" id="cedula" name="cedula" placeholder="1.234.567-8" required type="text" maxlength="8" inputmode="numeric">
                        </div>
                        <span class="mensaje-validacion" id="errorCedula"></span>
                    </div>

                    <div class="grupo-formulario">
                        <label class="etiqueta-formulario" for="contrasena">Contraseña</label>
                        <div class="contenedor-input">
                            <span class="material-symbols-outlined icono-input">lock</span>
                            <input class="control-formulario pr-12" id="contrasena" name="contrasena" placeholder="••••••••" required type="password">
                            <button class="btn-mostrar-contrasena" type="button" aria-label="Mostrar contraseña">
                                <span class="material-symbols-outlined" id="mostrarContrasena">visibility</span>
                            </button>
                        </div>
                        <span class="mensaje-validacion" id="errorContrasena"></span>
                    </div>

                    <button class="btn-enviar" id="botonEnviar" type="submit">
                        <span class="texto-boton">Ingresar</span>
                        <span class="material-symbols-outlined icono-boton">login</span>
                    </button>
                </form>

                <div class="pie-tarjeta">
                    <p>¿No tiene credenciales u olvidó su contraseña? Solicítelo a la administración del sistema de su área.</p>
                </div>
            </div>
        </div>
        <?php if ($usuariosPrueba !== []): ?>
        <aside class="panel-prueba" aria-label="Usuarios de prueba">
            <p class="panel-prueba-titulo">ENTORNO DE PRUEBA · usuarios ficticios</p>
            <p class="panel-prueba-ayuda">Elija un perfil para completar el formulario. Contraseña común: <code><?= htmlspecialchars($usuariosPrueba['contrasena'], ENT_QUOTES, 'UTF-8') ?></code></p>
            <div class="panel-prueba-lista">
                <?php foreach ($usuariosPrueba['usuarios'] as $u): ?>
                    <button type="button" class="perfil-prueba" data-cedula="<?= htmlspecialchars($u['cedula'], ENT_QUOTES, 'UTF-8') ?>" data-clave="<?= htmlspecialchars($usuariosPrueba['contrasena'], ENT_QUOTES, 'UTF-8') ?>">
                        <strong><?= htmlspecialchars($u['perfil'], ENT_QUOTES, 'UTF-8') ?></strong>
                        <span><?= htmlspecialchars($u['cedula'] . ' · ' . $u['roles'], ENT_QUOTES, 'UTF-8') ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </aside>
        <?php endif; ?>
    </main>

    <footer class="pie-global">
        <div class="contenido-pie">
            <span class="copyright-pie">
                © <?= date('Y') ?> <?= htmlspecialchars(Parametros::institucion(), ENT_QUOTES, 'UTF-8') ?> - S.I.G.S.M. Uso institucional.
            </span>
            <div class="enlaces-pie">
                <span>Protocolo de Privacidad</span>
                <span>Seguridad</span>
                <span>Soporte IT</span>
            </div>
        </div>
    </footer>

    <script src="assets/js/login.js"></script>
</body>
</html>