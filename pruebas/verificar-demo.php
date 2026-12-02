<?php
/*
 * VERIFICACIÓN DE UN DESPLIEGUE DE DEMOSTRACIÓN (no destructiva).
 * Se ejecuta dentro del pod de la instancia, contra http://127.0.0.1, con las cuentas del
 * archivo de usuarios de demostración (SIGSM_SEMILLA_USUARIOS). No provoca bloqueos ni
 * suspensiones. Crea una solicitud de verificación (aprobada y asignada) que queda en el escenario.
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
$jar = sys_get_temp_dir() . '/verif-' . getmypid();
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
function entrar(string $clave): bool
{
    global $u;
    [, $b] = http($clave, 'POST', '/Servicios%20Comunes/Autenticacion/procesar-login.php', ['cedula' => $u[$clave]['cedula'], 'contrasena' => $u[$clave]['contrasena']]);
    return (json_decode($b, true)['exito'] ?? false) === true;
}
function api(string $p, string $r, array $d): array
{
    [, $h] = http($p, 'GET', '/Servicios%20Comunes/Vista%20General/inicio.php');
    preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $h, $m);
    [$c, $b] = http($p, 'POST', $r, $d + ['csrf' => $m[1] ?? '']);
    return [$c, json_decode($b, true) ?? []];
}
function uno(string $sql, array $p = []): mixed
{
    $c = $GLOBALS['pdo']->prepare($sql);
    $c->execute($p);
    return $c->fetchColumn();
}

echo "1. Inicio de sesión de cada perfil\n";
foreach ($u as $clave => $x) {
    prueba("Login {$x['perfil']} ({$x['cedula']})", entrar($clave));
}
[, $b] = http('v1', 'POST', '/Servicios%20Comunes/Autenticacion/procesar-login.php', ['cedula' => '12345678', 'contrasena' => 'admin']);
prueba('La cuenta heredada de la línea base V1 (12345678) está deshabilitada', (json_decode($b, true)['exito'] ?? true) === false);

echo "2. Permisos por perfil (acceso directo a pantallas)\n";
$P = [
    'inicio' => '/Servicios%20Comunes/Vista%20General/inicio.php', 'nueva' => '/Modulo%20Ambulancias/Vista/form-traslado.php',
    'bandeja' => '/Modulo%20Ambulancias/Vista/bandeja-aprobacion.php', 'planif' => '/Modulo%20Ambulancias/Vista/planificacion.php',
    'flota' => '/Modulo%20Flota/Vista/flota.php', 'vehiculos' => '/Modulo%20Flota/Vista/vehiculos.php',
    'docs' => '/Modulo%20Documentacion/Vista/panel-documentacion.php', 'carga' => '/Modulo%20Documentacion/Vista/cargar-documento.php',
    'conf' => '/Modulo%20Documentacion/Vista/documentacion-confidencial.php', 'estad' => '/Modulo%20Encuestas/Vista/resultados-encuestas.php',
    'usuarios' => '/Modulo%20Administracion/Vista/usuarios.php', 'auditoria' => '/Modulo%20Administracion/Vista/auditoria.php',
];
$esperado = [
    'admin' => ['inicio', 'usuarios', 'auditoria'],
    'solicitante' => ['inicio', 'nueva', 'docs', 'estad'],
    'gestor' => ['inicio', 'nueva', 'bandeja', 'planif', 'flota'],
    'flota' => ['inicio', 'flota', 'vehiculos'],
    'chofer1' => ['inicio', 'planif', 'flota'],
    'docs' => ['inicio', 'docs', 'carga'],
    'visor' => ['inicio', 'docs', 'conf'],
    'analista' => ['inicio', 'estad'],
];
foreach ($esperado as $clave => $permitidas) {
    $errores = [];
    foreach ($P as $id => $ruta) {
        [$c] = http($clave, 'GET', $ruta);
        $debe = in_array($id, $permitidas, true) ? 200 : 403;
        if ($c !== $debe) {
            $errores[] = "$id=$c(esperado $debe)";
        }
    }
    prueba("Matriz de acceso de «{$u[$clave]['perfil']}»", $errores === [], implode(' ', $errores));
}

echo "3. Circuito de solicitud, aprobación y asignación\n";
$inst = static fn (string $n) => (int) uno('SELECT id_ubicacion FROM ubicacion WHERE nombre = :n', [':n' => $n]);
$previas = (int) uno("SELECT COUNT(*) FROM solicitud_traslado WHERE detalle_carga LIKE '%verificación de despliegue%'");
$dia = (new DateTimeImmutable('+' . (3 + intdiv($previas, 6)) . ' days'))->setTime(12 + 2 * ($previas % 6), 0); // franja nueva en cada corrida
[, $j] = api('solicitante', '/Modulo%20Ambulancias/Controlador/procesar-solicitud.php', [
    'accion' => 'crear', 'id_tipo_traslado' => uno("SELECT id_tipo_traslado FROM tipo_traslado WHERE codigo = 'MEDICAMENTOS'"),
    'detalle_carga' => 'Insumos de farmacia (verificación de despliegue, ficticio)', 'id_prioridad' => uno("SELECT id_prioridad FROM prioridad WHERE codigo = 'NORMAL'"),
    'origen_modo' => 'institucional', 'id_origen' => $inst('Hospital Pasteur'), 'destino_modo' => 'institucional', 'id_destino' => $inst('Hospital de Clínicas - Piso 8'),
    'fecha_hora' => $dia->format('Y-m-d\TH:i'),
]);
prueba('El solicitante crea una solicitud (queda Pendiente)', ($j['exito'] ?? false) === true, json_encode($j));
$sid = (int) ($j['id_solicitud'] ?? 0);
[, $j] = api('solicitante', '/Modulo%20Ambulancias/Controlador/procesar-solicitud.php', ['accion' => 'aprobar', 'id_solicitud' => $sid]);
prueba('El solicitante NO puede aprobar', ($j['exito'] ?? true) === false);
[, $j] = api('gestor', '/Modulo%20Ambulancias/Controlador/procesar-solicitud.php', ['accion' => 'aprobar', 'id_solicitud' => $sid, 'observacion' => 'Aprobada (verificación de despliegue)']);
prueba('El gestor aprueba → traslado Por asignar', ($j['exito'] ?? false) === true, json_encode($j));
$tid = (int) ($j['id_traslado'] ?? 0);
$v1 = (int) uno("SELECT id_vehiculo FROM vehiculo WHERE matricula = 'SAM-2468'");
$id = static fn (string $c) => (int) uno('SELECT id_usuario FROM usuario WHERE cedula = :c', [':c' => $GLOBALS['u'][$c]['cedula']]);
[, $j] = api('gestor', '/Modulo%20Ambulancias/Controlador/procesar-traslado.php', ['accion' => 'asignar', 'id_traslado' => $tid, 'id_vehiculo' => $v1,
    'id_chofer' => $id('chofer2'), 'id_acompanante' => $id('acomp2'), 'inicio' => $dia->format('Y-m-d\TH:i'), 'fin' => $dia->modify('+1 hour')->format('Y-m-d\TH:i')]);
prueba('El gestor asigna unidad y personal (reserva activa)', ($j['exito'] ?? false) === true && (int) uno("SELECT COUNT(*) FROM reserva_vehiculo WHERE id_traslado = $tid AND estado = 'activa'") === 1, json_encode($j));
$t2 = (int) uno("SELECT t.id_traslado FROM traslado t INNER JOIN estado_traslado e ON e.id_estado = t.id_estado_actual WHERE e.codigo = 'POR_ASIGNAR' AND t.id_traslado <> $tid LIMIT 1");
[, $j] = api('gestor', '/Modulo%20Ambulancias/Controlador/procesar-traslado.php', ['accion' => 'asignar', 'id_traslado' => $t2, 'id_vehiculo' => $v1,
    'id_chofer' => $id('chofer1'), 'id_acompanante' => $id('acomp1'), 'inicio' => $dia->modify('+30 minutes')->format('Y-m-d\TH:i'), 'fin' => $dia->modify('+90 minutes')->format('Y-m-d\TH:i')]);
prueba('La misma unidad no se puede reservar en una franja superpuesta', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'reservada'));
[, $h] = http('flota', 'GET', '/Modulo%20Flota/Vista/flota.php');
prueba('La flota muestra estados (disponible, mantenimiento, reservada)', str_contains($h, 'En mantenimiento') && str_contains($h, 'Disponible'));

echo "4. Documentación y confidencialidad\n";
$conf = (int) uno('SELECT id_documento FROM documento WHERE confidencial = 1 LIMIT 1');
[$c] = http('solicitante', 'GET', "/Modulo%20Documentacion/Controlador/servir-documento.php?id=$conf");
prueba('Un lector común NO puede abrir el PDF confidencial (403)', $c === 403);
[$c, $b] = http('visor', 'GET', "/Modulo%20Documentacion/Controlador/servir-documento.php?id=$conf&accion=ver");
prueba('El perfil confidencial abre el PDF confidencial', $c === 200 && str_starts_with($b, '%PDF'));
prueba('Ese acceso quedó en la auditoría', (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'documento.confidencial.ver' AND id_entidad = :d", [':d' => $conf]) >= 1);
[, $h] = http('docs', 'GET', '/Modulo%20Documentacion/Vista/panel-documentacion.php');
prueba('El panel común no lista documentos confidenciales', !str_contains($h, 'CONFIDENCIAL'));

echo "5. Encuestas y estadísticas\n";
foreach (['tipo=anio&anio=' . (date('Y') - 1), 'tipo=mes&mes=' . date('Y-m', strtotime('-1 month')), 'tipo=semana&semana=' . date('o-\WW', strtotime('-7 days')), 'tipo=rango'] as $q) {
    [$c, $h] = http('analista', 'GET', '/Modulo%20Encuestas/Vista/resultados-encuestas.php?' . $q);
    preg_match('/<p class="kpi-value">(\d+)<\/p>/', $h, $m);
    prueba("Estadísticas $q", $c === 200 && (int) ($m[1] ?? 0) > 0, 'respuestas=' . ($m[1] ?? '?'));
}

echo "6. Auditoría y aislamiento\n";
prueba('La auditoría registra inicios de sesión y operaciones', (int) uno("SELECT COUNT(DISTINCT accion) FROM auditoria") >= 8);
[$c, $h] = http('admin', 'GET', '/Modulo%20Administracion/Vista/auditoria.php?accion=auth.');
prueba('El administrador consulta la auditoría', $c === 200 && str_contains($h, 'auth.login.ok'));
prueba('Solo hay usuarios ficticios (rango 9999xxxx) más la cuenta base V1 deshabilitada',
    (int) uno("SELECT COUNT(*) FROM usuario WHERE cedula NOT LIKE '9999%' AND NOT (cedula = '12345678' AND activo = 0)") === 0);
prueba('El usuario de la aplicación no puede borrar la auditoría', (function () {
    try {
        $GLOBALS['pdo']->exec('DELETE FROM auditoria WHERE 1 = 0');
        return false;
    } catch (PDOException $e) {
        return str_contains($e->getMessage(), 'denied');
    }
})());
prueba('El usuario de la aplicación no ve ninguna otra base de datos', (int) uno("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name NOT IN ('information_schema', 'performance_schema', 'database_clinicas')") === 0);

echo "\nResultado: $ok correctas, " . count($mal) . " con fallo.\n";
foreach ($mal as $m) {
    echo "  - $m\n";
}
exit($mal === [] ? 0 : 1);
