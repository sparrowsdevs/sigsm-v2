<?php
/* Página 403 dentro del diseño del sistema (incluida por AuthController::protegerVista). */
if (get_included_files()[0] === __FILE__) { // abierto directo por URL: no es una página
    http_response_code(404);
    exit;
}
$tituloPagina = 'Acceso no autorizado';
$paginaActual = '';
require __DIR__ . '/encabezado.php';
?>
<section class="estado-vacio-pagina">
    <span class="material-symbols-outlined" aria-hidden="true">lock</span>
    <h1 class="page-title">No tiene permiso para ver esta sección</h1>
    <p class="page-subtitle">Su usuario no tiene asignado el permiso necesario. Si considera que debería tenerlo,
        solicítelo a la administración del sistema.</p>
    <p><a class="btn btn-primary" href="/Servicios%20Comunes/Vista%20General/inicio.php">Volver al inicio</a></p>
</section>
<?php require __DIR__ . '/pie.php'; ?>
