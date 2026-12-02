<?php
/*
 * Entrega de PDF (ver o descargar). Los archivos nunca se sirven directamente desde /uploads.
 *
 * Acceso:
 *  - Token del QR (paciente): solo documentos ACTIVOS y NO confidenciales.
 *  - Personal con sesión:
 *      comunes        → documentos.documento.ver (o gestionar);
 *      confidenciales → documentos.confidencial.ver (o .gestionar) — cada entrega queda AUDITADA;
 *      suspendidos    → solo quien gestiona ese tipo de documento.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Seguridad/AccesoPublico.php';
require_once __DIR__ . '/../Modelo/DocumentoModelo.php';

function denegar(int $codigoHttp, string $mensaje): never
{
    http_response_code($codigoHttp);
    header('Content-Type: text/plain; charset=utf-8');
    echo $mensaje;
    exit;
}

$idDocumento = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($idDocumento === false || $idDocumento === null || $idDocumento < 1) {
    denegar(400, 'Solicitud inválida.');
}
$comoDescarga = (($_GET['accion'] ?? 'ver') === 'descargar');
$documento = (new DocumentoModelo())->buscarPorId($idDocumento);
if ($documento === false) {
    denegar(404, 'Documento no disponible.');
}
$confidencial = (bool) $documento['confidencial'];
$auditarConfidencial = false;

if (AccesoPublico::tokenValido(is_string($_GET['t'] ?? null) ? $_GET['t'] : null)) {
    if ($confidencial || !$documento['activo']) {
        denegar(404, 'Documento no disponible.');
    }
} else {
    require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
    $auth = new AuthController();
    if (!$auth->sesionActiva()) {
        denegar(403, 'Acceso no autorizado.');
    }
    $gestiona = Autorizacion::puede($confidencial ? 'documentos.confidencial.gestionar' : 'documentos.documento.gestionar');
    $ve = $gestiona || Autorizacion::puede($confidencial ? 'documentos.confidencial.ver' : 'documentos.documento.ver');
    if (!$ve || (!$documento['activo'] && !$gestiona)) {
        Auditoria::registrarSeguro('documento.acceso_denegado', 'documento', $idDocumento, $confidencial ? 'Documento confidencial' : 'Documento común');
        denegar($ve ? 404 : 403, $ve ? 'Documento no disponible.' : 'No tiene permiso para ver este documento.');
    }
    $auditarConfidencial = $confidencial;
    session_write_close();
}

$nombreArchivo = basename((string) $documento['archivo_url']);
if (!preg_match('/^doc_[a-f0-9]+\.pdf$/', $nombreArchivo)) {
    denegar(404, 'Documento no disponible.');
}
$carpeta = realpath(__DIR__ . '/../uploads/documentos');
$ruta = $carpeta ? realpath($carpeta . DIRECTORY_SEPARATOR . $nombreArchivo) : false;
if ($ruta === false || strpos($ruta, $carpeta . DIRECTORY_SEPARATOR) !== 0 || !is_file($ruta)) {
    denegar(404, 'Archivo no encontrado.');
}

if ($auditarConfidencial) {
    Auditoria::registrar($comoDescarga ? 'documento.confidencial.descargar' : 'documento.confidencial.ver', 'documento', $idDocumento, null, null, $documento['titulo']);
}

$nombreVisible = preg_replace('/[^\p{L}\p{N} ._-]/u', '', (string) $documento['titulo']);
$nombreVisible = trim($nombreVisible) !== '' ? trim($nombreVisible) : 'documento';
$nombreAscii = preg_replace('/[^A-Za-z0-9 ._-]/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombreVisible) ?: 'documento');

header('Content-Type: application/pdf');
header('Content-Disposition: ' . ($comoDescarga ? 'attachment' : 'inline') . '; filename="' . $nombreAscii . '.pdf"; filename*=UTF-8\'\'' . rawurlencode($nombreVisible . '.pdf'));
header('Content-Length: ' . filesize($ruta));
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');
readfile($ruta);
exit;
