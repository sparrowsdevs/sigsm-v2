<?php
/*
 * Barra lateral + barra superior comunes. El menú se arma según los PERMISOS
 * del usuario (ver menu.php). Requiere $auth (AuthController) con sesión válida.
 */
if (get_included_files()[0] === __FILE__) { // abierto directo por URL: no es una página
    http_response_code(404);
    exit;
}
if (!isset($auth) || !($auth instanceof AuthController)) {
    throw new RuntimeException('navbar.php requiere que $auth (AuthController) ya esté inicializado.');
}
require_once __DIR__ . '/menu.php';
require_once __DIR__ . '/../Configuracion/Parametros.php';

$paginaActual = $paginaActual ?? '';
$nombreUsuario = trim(($_SESSION['nombre'] ?? '') . ' ' . ($_SESSION['apellido'] ?? ''));
$rolesVigentes = $_SESSION['roles_vigentes'] ?? [];
$textoRol = match (count($rolesVigentes)) {
    0 => 'Sin roles asignados',
    1 => $rolesVigentes[0]['nombre_rol'],
    default => $rolesVigentes[0]['nombre_rol'] . ' +' . (count($rolesVigentes) - 1),
};
$tituloRoles = implode(', ', array_map(static fn ($r) => $r['nombre_rol'] . ($r['area'] ? ' (' . $r['area'] . ')' : ''), $rolesVigentes));

// Contador de solicitudes pendientes para quien aprueba (respeta su alcance)
$contadores = [];
if (Autorizacion::puede('traslados.solicitud.aprobar')) {
    try {
        $p = [];
        $cond = Autorizacion::condicionAlcance('traslados.solicitud.aprobar', 's.id_usuario_solicita', 's.id_area_solicitante', $p, 'nav');
        $c = Conexion::obtenerConexion()->prepare(
            "SELECT COUNT(*) FROM solicitud_traslado s INNER JOIN estado_solicitud es ON es.id_estado_solicitud = s.id_estado_solicitud
              WHERE es.codigo = 'PENDIENTE' AND s.id_usuario_solicita <> :yo_nav AND $cond"
        );
        $c->execute($p + [':yo_nav' => (int) $_SESSION['id_usuario']]);
        $contadores['pendientes'] = (int) $c->fetchColumn();
    } catch (Throwable $e) {
        error_log('[S.I.G.S.M. menú] ' . $e->getMessage());
    }
}
?>
<link rel="stylesheet" href="/Servicios%20Comunes/Vista%20General/assets/css/navbar-v2.css?v=2.0.6">
<a class="saltar-contenido" href="#contenido">Saltar al contenido</a>
<aside class="barra-lateral" id="menu-lateral">
    <div class="encabezado-lateral">
        <img alt="Sparrows Devs" class="logo-marca" src="/img/sparrows-devs.png">
        <h2>S.I.G.S.M.</h2>
        <p><?= htmlspecialchars(Parametros::institucion(), ENT_QUOTES, 'UTF-8') ?></p>
    </div>

    <nav class="nav-lateral" aria-label="Menú principal">
        <?php foreach (sigsmMenu() as $seccion):
            $visibles = array_filter($seccion['items'], static fn ($i) => $i['permisos'] === null || Autorizacion::puedeAlguno($i['permisos']));
            if ($visibles === []) {
                continue;
            } ?>
            <?php if ($seccion['titulo'] !== null): ?>
                <p class="titulo-seccion-nav"><?= esc($seccion['titulo']) ?></p>
            <?php endif; ?>
            <?php foreach ($visibles as $item):
                $esPlanificacionPropia = $item['id'] === 'planificacion' && !Autorizacion::puede('traslados.planificacion.gestionar');
                $texto = $esPlanificacionPropia ? 'Mis traslados asignados' : $item['texto'];
                $n = isset($item['contador']) ? ($contadores[$item['contador']] ?? 0) : 0; ?>
                <a class="enlace-nav<?= $item['id'] === $paginaActual ? ' activo' : '' ?>" href="<?= esc($item['url']) ?>"<?= $item['id'] === $paginaActual ? ' aria-current="page"' : '' ?>>
                    <span class="material-symbols-outlined" aria-hidden="true"><?= esc($item['icono']) ?></span>
                    <span><?= esc($texto) ?></span>
                    <?php if ($n > 0): ?><span class="contador-nav" title="Solicitudes pendientes"><?= $n ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
</aside>

<header class="barra-superior">
    <div class="superior-izquierda">
        <button type="button" class="boton-menu" aria-controls="menu-lateral" aria-expanded="false" aria-label="Abrir menú">
            <span class="material-symbols-outlined">menu</span>
        </button>
        <?php if (SIGSM_ENTORNO === 'prueba'): ?>
            <span class="marca-entorno" title="Base de datos de prueba con datos ficticios">Entorno de prueba</span>
        <?php elseif (SIGSM_ENTORNO === 'demo'): ?>
            <?php /* Único aviso del entorno de validación: los registros no llevan etiquetas propias (2.0.5) */ ?>
            <span class="marca-entorno validacion" title="Entorno de validación: las personas, pacientes, traslados y documentos cargados no son reales"><span class="marca-larga">Entorno de validación</span><span class="marca-corta" aria-hidden="true">Validación</span></span>
        <?php endif; ?>
    </div>

    <div class="superior-derecha">
        <a class="perfil-usuario" href="/Servicios%20Comunes/Vista%20General/mi-cuenta.php" title="<?= esc($tituloRoles) ?>">
            <div class="info-usuario">
                <p class="nombre-usuario"><?= esc($nombreUsuario) ?></p>
                <p class="rol-usuario"><?= esc(mb_strtoupper($textoRol, 'UTF-8')) ?></p>
            </div>
        </a>

        <a href="/Servicios%20Comunes/Autenticacion/logout.php" class="btn-cerrar-sesion">
            <span class="material-symbols-outlined">logout</span>
            <span class="texto-cerrar-sesion">Cerrar Sesión</span>
        </a>
    </div>
</header>

<div class="fondo-menu" hidden></div>
<script src="/Servicios%20Comunes/Vista%20General/assets/js/navbar.js" defer></script>
