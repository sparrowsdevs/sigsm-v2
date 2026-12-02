<?php
/* Solo lectura: inicia sesión con cada cuenta de prueba y abre su pantalla de inicio (mismo cliente HTTP que verificar-demo.php). */
$def = require getenv('SIGSM_SEMILLA_USUARIOS');
$jar = sys_get_temp_dir() . '/logins-' . getmypid(); @mkdir($jar);
function http(string $p, string $m, string $r, array $d = []): array
{
    global $jar;
    $h = curl_init('http://127.0.0.1' . $r);
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => "$jar/$p", CURLOPT_COOKIEFILE => "$jar/$p", CURLOPT_TIMEOUT => 30]);
    if ($m === 'POST') { curl_setopt($h, CURLOPT_POSTFIELDS, $d); }
    $b = (string) curl_exec($h); $c = curl_getinfo($h, CURLINFO_RESPONSE_CODE); curl_close($h);
    return [$c, $b];
}
$ok = 0;
foreach ($def['usuarios'] as $x) {
    [, $b] = http($x['cedula'], 'POST', '/Servicios%20Comunes/Autenticacion/procesar-login.php', ['cedula' => $x['cedula'], 'contrasena' => $x['contrasena']]);
    $exito = (json_decode($b, true)['exito'] ?? false) === true;
    [$c, $html] = http($x['cedula'], 'GET', '/Servicios%20Comunes/Vista%20General/inicio.php');
    $bien = $exito && $c === 200 && str_contains($html, 'Hola,');
    $ok += $bien ? 1 : 0;
    echo ($bien ? '  ✔ ' : '  ✘ ') . $x['cedula'] . ' ' . $x['perfil'] . ($bien ? '' : " (login=" . var_export($exito, true) . ", inicio=$c)") . "\n";
}
echo "Inicios de sesión: $ok de " . count($def['usuarios']) . "\n";
