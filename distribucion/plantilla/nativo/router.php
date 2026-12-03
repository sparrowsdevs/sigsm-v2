<?php
/*
 * S.I.G.S.M. — enrutador para el servidor integrado de PHP (instalación nativa en Windows, uso de
 * capacitación o evaluación en un solo equipo). Reproduce las restricciones de la configuración de
 * Apache: sin listado de carpetas, sin acceso a uploads, database, docker, pruebas, ni a archivos de
 * configuración. Uso: php -S 127.0.0.1:PUERTO -t <aplicacion> router.php
 */
$ruta = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$ruta = '/' . ltrim(str_replace('\\', '/', $ruta), '/');
$denegar = static function (): bool { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); echo 'Acceso denegado.'; return true; };
if (str_contains($ruta, '/../') || str_ends_with($ruta, '/..')
    || preg_match('#^/(\.git|database|docker|entorno-v2|pruebas|distribucion)(/|$)#i', $ruta)
    || preg_match('#^/Modulo Documentacion/uploads(/|$)#i', $ruta)
    || preg_match('#(\.(md|yml|yaml|sql|sh|env|lock|log|ini)|/Dockerfile|/\.env[^/]*|/generar-hash\.php)$#i', $ruta)) {
    return $denegar();
}
$archivo = $_SERVER['DOCUMENT_ROOT'] . $ruta;
if (is_dir($archivo)) {
    if (is_file(rtrim($archivo, '/') . '/index.php')) {
        return false; // el servidor integrado ejecuta index.php
    }
    return $denegar(); // sin listado de carpetas
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
return false; // archivo existente: lo sirve (o ejecuta) el servidor integrado; inexistente: 404
