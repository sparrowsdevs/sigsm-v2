<?php
/*
 * Página pública de UN documento, a la que lleva su código QR (2.0.7).
 * URL: documento.php?d=<token> — el token (32 bytes aleatorios) es la única referencia: no hay ids ni rutas
 * en la URL, así que no se puede llegar a otro documento cambiando parámetros. Solo documentos activos y
 * no confidenciales. Sin sesión, sin indexación y sin referer.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Seguridad/AccesoPublico.php';
require_once __DIR__ . '/../Modelo/DocumentoModelo.php';
require_once __DIR__ . '/../../Servicios Comunes/Auditoria/Auditoria.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; frame-ancestors 'none'");
header('Cache-Control: private, max-age=0, must-revalidate');

$token = is_string($_GET['d'] ?? null) ? $_GET['d'] : '';
$documento = DocumentoModelo::tokenQrValido($token) ? (new DocumentoModelo())->buscarPorTokenQr($token) : false;
$disponible = $documento !== false && $documento['activo'] && !$documento['confidencial'];
if ($documento === false) {
    Auditoria::registrarSeguro('documento.qr.token_invalido', 'documento', null, 'Página de documento con token inexistente o mal formado');
}

function e(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
}

if (!$disponible) {
    http_response_code(404);
}
$urlPdf = '../Controlador/servir-documento.php?d=' . rawurlencode($token);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $disponible ? e($documento['titulo']) . ' · ' : '' ?>Hospital de Clínicas</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&family=Open+Sans:wght@400;600&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/panel-documentacion.css?v=2.0.7">
    <link rel="stylesheet" href="assets/css/repositorio-publico.css?v=2.0.7">
</head>
<body class="pagina-publica">
    <header class="publico-encabezado">
        <span class="material-symbols-outlined">local_hospital</span>
        <div>
            <p class="publico-hospital">Hospital de Clínicas</p>
            <p class="publico-subtitulo">Documento para pacientes</p>
        </div>
    </header>
    <main class="publico-contenedor documento-unico">
        <?php if (!$disponible): ?>
            <p class="estado-vacio"><span class="material-symbols-outlined">link_off</span>
                <span>Este documento no está disponible. Si escaneó un código impreso, consulte al personal del servicio.</span></p>
        <?php else: ?>
            <article class="doc-card">
                <div class="doc-card-body">
                    <div class="doc-header">
                        <span class="badge"><?= e($documento['nombre_categoria']) ?></span>
                        <span class="material-symbols-outlined text-muted">description</span>
                    </div>
                    <h1 class="doc-title"><?= e($documento['titulo']) ?></h1>
                    <?php if ($documento['descripcion']): ?><p class="doc-desc"><?= e($documento['descripcion']) ?></p><?php endif; ?>
                </div>
                <div class="doc-acciones">
                    <a class="btn-outline-primary" href="<?= e($urlPdf . '&accion=ver') ?>" target="_blank" rel="noopener noreferrer">
                        <span class="material-symbols-outlined icon-sm">visibility</span> Ver PDF</a>
                    <a class="btn-primary-solid" href="<?= e($urlPdf . '&accion=descargar') ?>">
                        <span class="material-symbols-outlined icon-sm">download</span> Descargar PDF</a>
                </div>
            </article>
            <p class="documento-nota">Este enlace abre solamente este documento. Puede guardarlo en su teléfono para consultarlo cuando lo necesite.</p>
        <?php endif; ?>
    </main>
</body>
</html>
