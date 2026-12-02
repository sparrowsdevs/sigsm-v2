<?php
/*
 * VERIFICACIÓN DE SOLO LECTURA del perfil funcionario (solicitante) en una instancia desplegada.
 * Se ejecuta dentro del pod, contra http://127.0.0.1, con el archivo de usuarios (SIGSM_SEMILLA_USUARIOS).
 * No crea ni modifica registros: solo inicia sesión (queda en la auditoría) y consulta pantallas.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require_once dirname(__DIR__) . '/Servicios Comunes/Conexion BD/conexion.php';

const BASE = 'http://127.0.0.1';
$def = require getenv('SIGSM_SEMILLA_USUARIOS');
$u = [];
foreach ($def['usuarios'] as $x) {
    $u[$x['clave']] = $x;
}
$pdo = Conexion::obtenerConexion();
$jar = sys_get_temp_dir() . '/verif-func-' . getmypid();
@mkdir($jar);
$ok = 0;
$mal = [];
function prueba(string $n, bool $c, string $d = ''): void
{
    global $ok, $mal;
    $c ? $ok++ : $mal[] = "$n $d";
    echo ($c ? '  ✔ ' : '  ✘ ') . $n . ($c || $d === '' ? '' : " — $d") . "\n";
}
function http(string $p, string $m, string $r, array $d = []): array
{
    global $jar;
    $h = curl_init(BASE . $r);
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => "$jar/$p", CURLOPT_COOKIEFILE => "$jar/$p", CURLOPT_TIMEOUT => 30]);
    if ($m === 'POST') {
        curl_setopt($h, CURLOPT_POSTFIELDS, $d);
    }
    $b = (string) curl_exec($h);
    $c = curl_getinfo($h, CURLINFO_RESPONSE_CODE);
    curl_close($h);
    return [$c, $b];
}
function uno(string $sql, array $p = []): mixed
{
    $c = $GLOBALS['pdo']->prepare($sql);
    $c->execute($p);
    return $c->fetchColumn();
}

$s = $u['solicitante'];
[, $b] = http('f', 'POST', '/Servicios%20Comunes/Autenticacion/procesar-login.php', ['cedula' => $s['cedula'], 'contrasena' => $s['contrasena']]);
prueba("Login del funcionario ({$s['cedula']})", (json_decode($b, true)['exito'] ?? false) === true);

$yo = (int) uno('SELECT id_usuario FROM usuario WHERE cedula = :c', [':c' => $s['cedula']]);
$propias = (int) uno('SELECT COUNT(*) FROM solicitud_traslado WHERE id_usuario_solicita = :u', [':u' => $yo]);
$propia = (int) uno('SELECT MAX(id_solicitud) FROM solicitud_traslado WHERE id_usuario_solicita = :u', [':u' => $yo]);
$ajena = (int) uno('SELECT MAX(id_solicitud) FROM solicitud_traslado WHERE id_usuario_solicita <> :u', [':u' => $yo]);
$cod = static fn (int $i): string => sprintf('SOL-%05d', $i);
$MS = '/Modulo%20Ambulancias/Vista/mis-solicitudes.php';

[$c, $h] = http('f', 'GET', $MS);
prueba("Mis solicitudes: lista solo las propias ($propias)", $c === 200 && ($propias === 0 || str_contains($h, "de $propias solicitud")));
prueba('Mis solicitudes: buscador por texto, tipo y fechas', str_contains($h, 'name="texto"') && str_contains($h, 'name="tipo"') && str_contains($h, 'name="desde"') && str_contains($h, 'name="hasta"'));
if ($propia > 0) {
    [$c, $h] = http('f', 'GET', $MS . '?texto=' . $cod($propia));
    prueba('Búsqueda por código propio: la encuentra', $c === 200 && str_contains($h, $cod($propia)));
    [$c] = http('f', 'GET', '/Modulo%20Ambulancias/Vista/seguimiento.php?id=' . $propia);
    prueba('Seguimiento de una solicitud propia: 200', $c === 200);
}
if ($ajena > 0) {
    [$c, $h] = http('f', 'GET', $MS . '?texto=' . $cod($ajena));
    prueba('Búsqueda por código ajeno: no la muestra', $c === 200 && str_contains($h, 'Ninguna de sus solicitudes coincide'));
    [$c] = http('f', 'GET', '/Modulo%20Ambulancias/Vista/seguimiento.php?id=' . $ajena);
    prueba('Seguimiento de una solicitud ajena: denegado (404)', $c === 404, "código $c");
}
[$c, $h] = http('f', 'GET', $MS . '?desde=2026-12-31&hasta=2025-01-01&texto=%25');
prueba('Rango invertido se ordena y el comodín no amplía el alcance', $c === 200 && str_contains($h, 'name="desde" value="2025-01-01"') && ($propias === 0 || !str_contains($h, 'Ninguna de sus')));
[$c, $h] = http('f', 'GET', '/Modulo%20Documentacion/Vista/panel-documentacion.php');
prueba('Documentación común: buscador y filtros por categoría', $c === 200 && str_contains($h, 'buscadorDocumentos') && str_contains($h, 'filtrosCategoria'));
prueba('Documentación común: no lista documentos confidenciales', !str_contains(strtolower($h), 'confidencial</span>'));
$negadas = [];
foreach (['bandeja-aprobacion' => '/Modulo%20Ambulancias/Vista/bandeja-aprobacion.php', 'planificacion' => '/Modulo%20Ambulancias/Vista/planificacion.php',
          'historial' => '/Modulo%20Ambulancias/Vista/historial-traslados.php', 'flota' => '/Modulo%20Flota/Vista/flota.php',
          'usuarios' => '/Modulo%20Administracion/Vista/usuarios.php', 'auditoria' => '/Modulo%20Administracion/Vista/auditoria.php',
          'confidencial' => '/Modulo%20Documentacion/Vista/documentacion-confidencial.php', 'carga' => '/Modulo%20Documentacion/Vista/cargar-documento.php'] as $n => $r) {
    [$c] = http('f', 'GET', $r);
    if (!in_array($c, [302, 403], true)) {
        $negadas[] = "$n=$c";
    }
}
prueba('Sin acceso a aprobación, planificación, historial, flota, administración, auditoría, confidencial ni carga', $negadas === [], implode(', ', $negadas));
[, $h] = http('f', 'GET', '/Servicios%20Comunes/Vista%20General/inicio.php');
preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $h, $m);
[$c] = http('f', 'POST', '/Modulo%20Ambulancias/Controlador/procesar-solicitud.php', ['accion' => 'aprobar', 'id_solicitud' => 0, 'csrf' => $m[1] ?? '']);
prueba('La API rechaza que apruebe solicitudes (403)', $c === 403, "código $c");

echo "\nResultado: $ok correctas, " . count($mal) . " con fallo.\n";
exit($mal === [] ? 0 : 1);
