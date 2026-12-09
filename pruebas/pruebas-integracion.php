<?php
/*
 * PRUEBAS DE INTEGRACIÓN DE S.I.G.S.M. V2 (HTTP real contra el entorno de prueba).
 *
 * Requiere la base de prueba recién creada con la semilla:
 *   entorno-v2/recrear-base-prueba.sh
 *   docker compose -f entorno-v2/docker-compose.yml exec app php pruebas/pruebas-integracion.php
 *
 * Se niega a correr fuera de SIGSM_ENTORNO=prueba. Cada prueba verifica el RESULTADO
 * (respuesta, estado en la base, auditoría), no solo que la página cargue.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('SIGSM_ENTORNO') !== 'prueba') {
    fwrite(STDERR, "Solo en el entorno de prueba.\n");
    exit(1);
}
require_once dirname(__DIR__) . '/Servicios Comunes/Conexion BD/conexion.php';
require_once dirname(__DIR__) . '/Servicios Comunes/Permisos/Autorizacion.php';
require_once dirname(__DIR__) . '/Modulo Encuestas/Modelo/EncuestaModelo.php';

const BASE = 'http://localhost';
const CLAVE = 'Prueba.2026!';
$pdo = Conexion::obtenerConexion();
$resultados = ['ok' => 0, 'fallo' => 0];
$fallos = [];
$respuestasCrudas = [];
$tokens = [];
$jar = sys_get_temp_dir() . '/sigsm-pruebas-' . getmypid();
@mkdir($jar);

require_once dirname(__DIR__) . '/Servicios Comunes/Configuracion/Fechas.php';

function prueba(string $nombre, bool $condicion, string $detalle = ''): void
{
    global $resultados, $fallos;
    if ($condicion) {
        $resultados['ok']++;
        echo "  \033[32m✔\033[0m $nombre\n";
    } else {
        $resultados['fallo']++;
        $fallos[] = $nombre . ($detalle !== '' ? " — $detalle" : '');
        echo "  \033[31m✘ $nombre\033[0m" . ($detalle !== '' ? " — $detalle" : '') . "\n";
    }
}

function seccion(string $t): void
{
    echo "\n\033[1m$t\033[0m\n";
}

/** Petición HTTP con cookie por perfil. Devuelve [código, cuerpo, cabeceras]. */
function http(string $perfil, string $metodo, string $ruta, array $datos = [], array $cabeceras = [], bool $seguir = false): array
{
    global $jar, $respuestasCrudas;
    $ch = curl_init(BASE . $ruta);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => $seguir,
        CURLOPT_COOKIEJAR => "$jar/$perfil.txt", CURLOPT_COOKIEFILE => "$jar/$perfil.txt",
        CURLOPT_HTTPHEADER => $cabeceras, CURLOPT_TIMEOUT => 30,
    ]);
    if ($metodo === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $datos);
    }
    $r = curl_exec($ch);
    $tam = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $codigo = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $respuestasCrudas[] = substr((string) $r, $tam);
    return [$codigo, substr((string) $r, $tam), substr((string) $r, 0, $tam)];
}

function login(string $cedula, string $clave = CLAVE): array
{
    @unlink($GLOBALS['jar'] . "/$cedula.txt");
    unset($GLOBALS['tokens'][$cedula]);
    [$c, $cuerpo] = http($cedula, 'POST', '/Servicios%20Comunes/Autenticacion/procesar-login.php', ['cedula' => $cedula, 'contrasena' => $clave]);
    return json_decode($cuerpo, true) ?? ['exito' => false, 'codigo' => $c];
}

function csrf(string $perfil): string
{
    [, $html] = http($perfil, 'GET', '/Servicios%20Comunes/Vista%20General/inicio.php');
    preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $html, $m);
    return $m[1] ?? '';
}

/** POST a un endpoint JSON con CSRF. Devuelve [código, json]. */
function api(string $perfil, string $endpoint, array $datos, ?string $token = null): array
{
    $token ??= ($GLOBALS['tokens'][$perfil] ??= csrf($perfil));
    [$c, $cuerpo] = http($perfil, 'POST', $endpoint, $datos + ['csrf' => $token]);
    return [$c, json_decode($cuerpo, true) ?? ['crudo' => mb_substr($cuerpo, 0, 200)]];
}

function uno(string $sql, array $p = []): mixed
{
    $c = $GLOBALS['pdo']->prepare($sql);
    $c->execute($p);
    return $c->fetchColumn();
}

function idUsuario(string $cedula): int
{
    return (int) uno('SELECT id_usuario FROM usuario WHERE cedula = :c', [':c' => $cedula]);
}

$SOL = '/Modulo%20Ambulancias/Controlador/procesar-solicitud.php';
$TRA = '/Modulo%20Ambulancias/Controlador/procesar-traslado.php';
$FLO = '/Modulo%20Flota/Controlador/procesar-flota.php';
$USU = '/Modulo%20Administracion/Controlador/procesar-usuarios.php';
$ROL = '/Modulo%20Administracion/Controlador/procesar-roles.php';
$DOC = '/Modulo%20Documentacion/Controlador/procesar-documento.php';
$SERV = '/Modulo%20Documentacion/Controlador/servir-documento.php';
$fh = static fn (string $mod, int $h, int $m = 0): string => (new DateTimeImmutable($mod))->setTime($h, $m)->format('Y-m-d\TH:i');
$id = static fn (string $sql, array $p = []) => (int) uno($sql, $p);
$inst = static fn (string $nombre) => $GLOBALS['pdo']->query('SELECT id_ubicacion FROM ubicacion WHERE nombre = ' . $GLOBALS['pdo']->quote($nombre))->fetchColumn();
$tipo = static fn (string $c) => (int) uno('SELECT id_tipo_traslado FROM tipo_traslado WHERE codigo = :c', [':c' => $c]);
$prio = (int) uno("SELECT id_prioridad FROM prioridad WHERE codigo = 'NORMAL'");
$veh = static fn (string $m) => (int) uno('SELECT id_vehiculo FROM vehiculo WHERE matricula = :m', [':m' => $m]);

// =====================================================================
seccion('1. Autenticación y sesión');
// =====================================================================
http('fijacion', 'GET', '/index.php');
preg_match('/sigsm_sesion\s+(\S+)/', (string) @file_get_contents("$jar/fijacion.txt"), $m1);
[, $cuerpo] = http('fijacion', 'POST', '/Servicios%20Comunes/Autenticacion/procesar-login.php', ['cedula' => '10000002', 'contrasena' => CLAVE]);
preg_match('/sigsm_sesion\s+(\S+)/', (string) @file_get_contents("$jar/fijacion.txt"), $m2);
prueba('El id de sesión cambia al iniciar sesión (anti fijación)', isset($m1[1], $m2[1]) && $m1[1] !== $m2[1], ($m1[1] ?? '?') . ' → ' . ($m2[1] ?? '?'));
$r = login('10000002');
prueba('Login correcto devuelve redirección al Inicio', $r['exito'] === true && str_contains($r['redireccion'] ?? '', 'inicio.php'));
$r = login('10000002', 'incorrecta');
prueba('Contraseña incorrecta: mensaje genérico', $r['exito'] === false && str_contains($r['mensaje'], 'incorrectas'));
$r = login('99999999');
prueba('Cédula inexistente: mismo mensaje genérico', $r['exito'] === false && str_contains($r['mensaje'], 'incorrectas'));
$r = login('10000015');
prueba('Usuario suspendido no puede ingresar', $r['exito'] === false);
for ($i = 0; $i < 5; $i++) {
    $r = login('10000012', 'mal-' . $i);
}
$r = login('10000012');
prueba('Tras 5 intentos fallidos la cuenta queda bloqueada temporalmente (aun con la clave correcta)', $r['exito'] === false && str_contains($r['mensaje'], 'Demasiados'));
prueba('El bloqueo quedó auditado', (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'auth.login.bloqueado'") >= 1);
login('10000001');
[, $j] = api('10000001', $USU, ['accion' => 'reactivar', 'id_usuario' => idUsuario('10000012')]);
$r = login('10000012');
prueba('El administrador libera el bloqueo (reactivar) y el usuario vuelve a ingresar', $r['exito'] === true, json_encode($j));
login('10000002');
[$c] = http('10000002', 'GET', '/Servicios%20Comunes/Autenticacion/logout.php');
[$c2, , $cab2] = http('10000002', 'GET', '/Modulo%20Ambulancias/Vista/mis-solicitudes.php');
prueba('Después del logout las pantallas redirigen al login', $c2 === 302 && str_contains($cab2, 'index.php?volver='));
login('10000002');
[$c] = http('10000002', 'POST', $SOL, ['accion' => 'crear']);
prueba('POST sin token CSRF es rechazado (403)', $c === 403);
[$c, $j] = api('10000002', $SOL, ['accion' => 'crear'], 'token-falso');
prueba('POST con token CSRF falso es rechazado (403)', $c === 403);
[$c] = http('anon', 'POST', $SOL, ['accion' => 'crear']);
prueba('Endpoint sin sesión responde 401', $c === 401);

// =====================================================================
seccion('2. Control de acceso directo a endpoints y pantallas');
// =====================================================================
login('10000003'); login('10000004'); login('10000005'); login('10000006'); login('10000007'); login('10000008');
login('10000009'); login('10000010'); login('10000011'); login('10000013'); login('10000014'); login('10000016');
[$c] = api('10000002', $TRA, ['accion' => 'asignar', 'id_traslado' => 1]);
prueba('Solicitante NO puede asignar traslados (403)', $c === 403);
[$c] = api('10000002', $SOL, ['accion' => 'aprobar', 'id_solicitud' => 5]);
prueba('Solicitante NO puede aprobar (403)', $c === 403);
[$c] = api('10000011', $FLO, ['accion' => 'crear', 'matricula' => 'XXX-1111', 'id_tipo_vehiculo' => 1]);
prueba('Analista de encuestas NO puede crear vehículos (403)', $c === 403);
[$c] = api('10000005', $SOL, ['accion' => 'crear']);
prueba('Gestor de flota NO puede crear solicitudes (403)', $c === 403);
[$c] = api('10000006', $TRA, ['accion' => 'cancelar', 'id_traslado' => 1, 'motivo' => 'prueba']);
prueba('Personal de traslado NO puede cancelar traslados (403)', $c === 403);
[$c] = api('10000013', $USU, ['accion' => 'otorgar', 'id_usuario' => idUsuario('10000008'), 'id_rol' => 1]);
prueba('Jefa de área NO puede otorgar roles (403)', $c === 403);
[$c] = http('10000002', 'GET', '/Modulo%20Administracion/Vista/auditoria.php');
prueba('Pantalla de auditoría sin permiso → 403', $c === 403);
[$c] = api('10000002', $SOL, ['accion' => 'inexistente']);
prueba('Acción no declarada → 400 (denegación por defecto)', $c === 400);
// Alcance por área: Elena gestiona solo Unidad de Enlace
$solEnf = $id("SELECT s.id_solicitud FROM solicitud_traslado s INNER JOIN estado_solicitud e ON e.id_estado_solicitud = s.id_estado_solicitud
                 INNER JOIN area a ON a.id_area = s.id_area_solicitante WHERE e.codigo = 'PENDIENTE' AND a.nombre LIKE 'Enfermer%' ORDER BY s.id_solicitud LIMIT 1");
[$c] = api('10000004', $SOL, ['accion' => 'aprobar', 'id_solicitud' => $solEnf]);
prueba('Gestora de área NO puede aprobar solicitudes de otra área (404 fuera de alcance)', $c === 404);
[$c] = http('10000002', 'GET', '/Modulo%20Ambulancias/Vista/seguimiento.php?id=7');
prueba('Solicitante NO ve el detalle de solicitudes ajenas (404)', $c === 404);
[$c] = api('10000013', $USU, ['accion' => 'suspender', 'id_usuario' => idUsuario('10000003'), 'motivo' => 'prueba de alcance']);
prueba('Jefa de enfermería NO puede suspender usuarios de otra área (404)', $c === 404);

// =====================================================================
seccion('3. Solicitudes: validaciones por tipo');
// =====================================================================
$base = ['accion' => 'crear', 'id_prioridad' => $prio, 'origen_modo' => 'institucional', 'id_origen' => $inst('Hospital de Clínicas - Piso 8'),
         'destino_modo' => 'institucional', 'id_destino' => $inst('Hospital Pasteur'), 'fecha_hora' => $fh('+5 days', 9)];
[, $j] = api('10000002', $SOL, $base + ['id_tipo_traslado' => $tipo('PACIENTE'), 'id_tipo_elemento' => 1]);
prueba('Paciente sin cédula → rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'cédula'));
[, $j] = api('10000002', $SOL, $base + ['id_tipo_traslado' => $tipo('MEDICAMENTOS')]);
prueba('Medicamentos sin descripción de carga → rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'Describa'));
[, $j] = api('10000002', $SOL, $base + ['id_tipo_traslado' => $tipo('MEDICAMENTOS'), 'detalle_carga' => 'Cajas', 'contiene_confidencial' => '1', 'conf_descripcion' => 'x y z']);
prueba('Confidencial en un tipo que no lo admite → rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'no admite'));
[, $j] = api('10000002', $SOL, ['fecha_hora' => $fh('-1 day', 9)] + $base + ['id_tipo_traslado' => $tipo('MEDICAMENTOS'), 'detalle_carga' => 'Cajas']);
prueba('Fecha en el pasado → rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'pasado'));
[, $j] = api('10000002', $SOL, ['id_destino' => $base['id_origen']] + $base + ['id_tipo_traslado' => $tipo('MEDICAMENTOS'), 'detalle_carga' => 'Cajas']);
prueba('Origen igual al destino → rechazado', $j['exito'] === false);
[, $j] = api('10000002', $SOL, ['destino_modo' => 'direccion', 'destino_calle' => 'Calle Ficticia', 'destino_numero' => 'abc', 'destino_localidad' => 'Montevideo'] + $base + ['id_tipo_traslado' => $tipo('MEDICAMENTOS'), 'detalle_carga' => 'Cajas']);
prueba('Dirección con número de puerta inválido → rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'Número de puerta'));
[, $j] = api('10000002', $SOL, ['destino_modo' => 'direccion', 'destino_calle' => 'Calle Ficticia', 'destino_numero' => '2020 bis', 'destino_esquina' => 'Otra', 'destino_localidad' => 'Montevideo'] + $base
    + ['id_tipo_traslado' => $tipo('PACIENTE'), 'id_tipo_elemento' => 1, 'ci_paciente' => '90000099', 'nombre_paciente' => 'Paciente', 'apellido_paciente' => 'Ficticio Prueba']);
prueba('Solicitud de paciente con dirección particular → creada Pendiente', $j['exito'] === true, json_encode($j));
$solDir = (int) ($j['id_solicitud'] ?? 0);
prueba('La dirección particular NO se agrega al catálogo institucional',
    (int) uno('SELECT u.es_institucional FROM solicitud_traslado s INNER JOIN ubicacion u ON u.id_ubicacion = s.id_destino WHERE s.id_solicitud = :s', [':s' => $solDir]) === 0);
$navidad = new DateTimeImmutable(date('Y') . '-12-25 10:00');
if ($navidad < new DateTimeImmutable()) {
    $navidad = $navidad->modify('+1 year');
}
[, $j] = api('10000002', $SOL, ['fecha_hora' => $navidad->format('Y-m-d\TH:i')] + $base + ['id_tipo_traslado' => $tipo('MEDICAMENTOS'), 'detalle_carga' => 'Cajas']);
prueba('Solicitud en Navidad queda marcada como fecha especial', ($j['fecha_especial'] ?? '') === 'Navidad', json_encode($j));
[, $j] = api('10000002', $SOL, ['accion' => 'consultar-fecha', 'fecha_hora' => $navidad->format('Y-m-d\TH:i')]);
prueba('El formulario consulta y anticipa la fecha especial', ($j['fecha_especial']['nombre'] ?? '') === 'Navidad');

// =====================================================================
seccion('4. Aprobación: separación de funciones, rechazo y trazabilidad');
// =====================================================================
[, $j] = api('10000003', $SOL, $base + ['id_tipo_traslado' => $tipo('EQUIPAMIENTO'), 'detalle_carga' => 'Monitor (ficticio)']);
$propia = (int) $j['id_solicitud'];
[$c, $j] = api('10000003', $SOL, ['accion' => 'aprobar', 'id_solicitud' => $propia]);
prueba('El gestor NO puede aprobar su propia solicitud', $j['exito'] === false && str_contains($j['mensaje'], 'creada por usted'), json_encode($j));
prueba('El intento de autoaprobación quedó auditado', (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'solicitud.aprobar' AND resultado = 'denegado' AND id_entidad = :s", [':s' => $propia]) === 1);
[, $j] = api('10000009', $SOL, ['accion' => 'aprobar', 'id_solicitud' => $propia, 'observacion' => 'Aprobada por otra gestora']);
prueba('Otra gestora sí puede aprobarla → genera traslado Por asignar', $j['exito'] === true && ($j['id_traslado'] ?? 0) > 0, json_encode($j));
$trPropia = (int) ($j['id_traslado'] ?? 0);
prueba('La solicitud registra quién y cuándo resolvió', idUsuario('10000009') === (int) uno('SELECT id_usuario_resuelve FROM solicitud_traslado WHERE id_solicitud = :s', [':s' => $propia]));
[, $j] = api('10000003', $SOL, ['accion' => 'aprobar', 'id_solicitud' => $propia]);
prueba('No se puede volver a resolver una solicitud resuelta', $j['exito'] === false);
[, $j] = api('10000003', $SOL, ['accion' => 'rechazar', 'id_solicitud' => $solDir, 'observacion' => '']);
prueba('Rechazar sin observación → rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'motivo'));
[, $j] = api('10000003', $SOL, ['accion' => 'rechazar', 'id_solicitud' => $solDir, 'observacion' => 'Falta autorización médica (dato de prueba)']);
prueba('Rechazar con observación → OK', $j['exito'] === true);
$h = $pdo->query("SELECT h.estado_anterior, es.codigo, h.observacion FROM historial_estado h LEFT JOIN estado_solicitud es ON es.id_estado_solicitud = h.id_estado_solicitud WHERE h.id_solicitud = $solDir ORDER BY h.id_historial")->fetchAll();
prueba('Historial con estado anterior y observación', count($h) === 2 && $h[1]['estado_anterior'] === 'PENDIENTE' && $h[1]['codigo'] === 'RECHAZADA' && str_contains((string) $h[1]['observacion'], 'autorización'));
[, $j] = api('10000002', $SOL, ['accion' => 'cancelar', 'id_solicitud' => $propia, 'motivo' => 'x']);
prueba('Solicitante no puede cancelar solicitudes ajenas (fuera de alcance)', $j['exito'] === false);

// =====================================================================
seccion('5. Asignación de flota sin conflictos');
// =====================================================================
$nuevoTraslado = function (string $mod, int $h, int $m = 0) use ($base, $tipo, $fh): int {
    [, $j] = api('10000002', $GLOBALS['SOL'], ['fecha_hora' => $fh($mod, $h, $m)] + $base + ['id_tipo_traslado' => $tipo('EQUIPAMIENTO'), 'detalle_carga' => 'Carga de prueba']);
    [, $a] = api('10000003', $GLOBALS['SOL'], ['accion' => 'aprobar', 'id_solicitud' => $j['id_solicitud']]);
    return (int) $a['id_traslado'];
};
$movil2 = $veh('SAM-5678');
$t1 = $nuevoTraslado('+6 days', 9);
$t2 = $nuevoTraslado('+6 days', 9, 30);
$asig = static fn (int $t, int $v, string $chofer, ?string $acomp, string $ini, string $fin) => api('10000003', $GLOBALS['TRA'], ['accion' => 'asignar', 'id_traslado' => $t, 'id_vehiculo' => $v,
    'id_chofer' => idUsuario($chofer), 'id_acompanante' => $acomp ? idUsuario($acomp) : '', 'inicio' => $ini, 'fin' => $fin]);
[, $j] = $asig($t1, $movil2, '10000006', null, $fh('+6 days', 9), $fh('+6 days', 10));
prueba('Sin acompañante → rechazado (configuración «el chofer no viaja solo»)', $j['exito'] === false && str_contains($j['mensaje'], 'acompañante'));
[, $j] = $asig($t1, $movil2, '10000002', '10000008', $fh('+6 days', 9), $fh('+6 days', 10));
prueba('Un usuario sin rol de personal de traslado no puede ser chofer', $j['exito'] === false && str_contains($j['mensaje'], 'Personal de traslado'));
[, $j] = $asig($t1, $movil2, '10000006', '10000008', $fh('+6 days', 9), $fh('+6 days', 10));
prueba('Asignación válida → Asignado + reserva activa', $j['exito'] === true && (int) uno("SELECT COUNT(*) FROM reserva_vehiculo WHERE id_traslado = $t1 AND estado = 'activa'") === 1, json_encode($j));
[, $j] = $asig($t2, $movil2, '10000007', '10000016', $fh('+6 days', 9, 30), $fh('+6 days', 10, 30));
prueba('Misma unidad en franja superpuesta → rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'reservada'), json_encode($j));
[, $j] = $asig($t2, $veh('SAM-2468'), '10000006', '10000016', $fh('+6 days', 9, 30), $fh('+6 days', 10, 30));
prueba('Mismo chofer en franja superpuesta (otra unidad) → rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'ya tiene asignado'), json_encode($j));
[, $j] = $asig($t2, $veh('SAM-9999'), '10000007', '10000016', $fh('+6 days', 11), $fh('+6 days', 12));
prueba('Unidad en mantenimiento → rechazada', $j['exito'] === false && str_contains($j['mensaje'], 'mantenimiento'), json_encode($j));
$t3 = $nuevoTraslado('+1 day', 15);
[, $j] = $asig($t3, $veh('SAM-2468'), '10000007', '10000016', $fh('+1 day', 15), $fh('+1 day', 17));
prueba('Unidad «disponible hasta las 16:00» no se reserva para 15–17 h', $j['exito'] === false && str_contains($j['mensaje'], 'no está disponible'), json_encode($j));
[, $j] = $asig($t2, $movil2, '10000007', '10000016', $fh('+6 days', 10), $fh('+6 days', 11));
prueba('Franja contigua (10:00 tras una reserva que termina 10:00) → permitida', $j['exito'] === true, json_encode($j));
[, $j] = api('10000003', $TRA, ['accion' => 'disponibilidad', 'id_traslado' => $t3, 'inicio' => $fh('+6 days', 9, 15), 'fin' => $fh('+6 days', 9, 45)]);
$m2 = array_values(array_filter($j['vehiculos'] ?? [], static fn ($v) => $v['id_vehiculo'] === $movil2))[0] ?? null;
prueba('La consulta de disponibilidad explica por qué una unidad no está libre', $m2 !== null && $m2['disponible'] === false && str_contains((string) $m2['motivo'], 'reservada'));

// Concurrencia real: dos asignaciones simultáneas de la misma unidad y franja
$c1 = $nuevoTraslado('+7 days', 14);
$c2 = $nuevoTraslado('+7 days', 14);
$tokG = csrf('10000003');
$tokV = csrf('10000009');
$mh = curl_multi_init();
$hs = [];
foreach ([[$c1, '10000003', $tokG, '10000006', '10000008'], [$c2, '10000009', $tokV, '10000007', '10000016']] as [$t, $perfil, $tok, $ch, $ac]) {
    $h = curl_init(BASE . $TRA);
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_COOKIEFILE => "$jar/$perfil.txt", CURLOPT_POSTFIELDS => [
        'accion' => 'asignar', 'id_traslado' => $t, 'id_vehiculo' => $veh('SAM-1357'), 'id_chofer' => idUsuario($ch), 'id_acompanante' => idUsuario($ac),
        'inicio' => $fh('+7 days', 14), 'fin' => $fh('+7 days', 15), 'csrf' => $tok]]);
    curl_multi_add_handle($mh, $h);
    $hs[] = $h;
}
do {
    curl_multi_exec($mh, $activos);
    curl_multi_select($mh);
} while ($activos > 0);
$exitos = 0;
foreach ($hs as $h) {
    $exitos += (json_decode((string) curl_multi_getcontent($h), true)['exito'] ?? false) ? 1 : 0;
}
prueba('Concurrencia: de dos asignaciones simultáneas de la misma unidad/franja, exactamente una tiene éxito', $exitos === 1, "éxitos=$exitos");
prueba('Concurrencia: queda una sola reserva activa para esa unidad y franja',
    (int) uno("SELECT COUNT(*) FROM reserva_vehiculo WHERE id_vehiculo = :v AND estado = 'activa' AND inicio < :f AND fin > :i", [':v' => $veh('SAM-1357'), ':i' => str_replace('T', ' ', $fh('+7 days', 14)), ':f' => str_replace('T', ' ', $fh('+7 days', 15))]) === 1);
[, $j] = api('10000005', $FLO, ['accion' => 'indisponibilidad', 'id_vehiculo' => $movil2, 'inicio' => $fh('+6 days', 9, 30), 'fin' => $fh('+6 days', 12), 'motivo' => 'mantenimiento']);
prueba('No se puede registrar una indisponibilidad que choca con reservas activas', $j['exito'] === false && str_contains($j['mensaje'], 'reservado'));

// =====================================================================
seccion('6. Ejecución, entrega y documentación confidencial');
// =====================================================================
[, $j] = api('10000007', $TRA, ['accion' => 'iniciar', 'id_traslado' => $t1]);
prueba('Personal NO asignado no puede iniciar el traslado', $j['exito'] === false);
[, $j] = api('10000006', $TRA, ['accion' => 'iniciar', 'id_traslado' => $t1]);
prueba('Chofer asignado inicia → En curso', $j['exito'] === true && uno("SELECT e.codigo FROM traslado t INNER JOIN estado_traslado e ON e.id_estado = t.id_estado_actual WHERE t.id_traslado = $t1") === 'EN_CURSO');
[, $j] = api('10000006', $TRA, ['accion' => 'finalizar', 'id_traslado' => $t1, 'recibido_por_nombre' => 'Receptor Ficticio', 'conforme' => '1']);
prueba('Chofer finaliza y registra la entrega', $j['exito'] === true && (int) uno("SELECT COUNT(*) FROM entrega WHERE id_traslado = $t1") === 1);
prueba('La reserva pasó a «cumplida»', uno("SELECT estado FROM reserva_vehiculo WHERE id_traslado = $t1") === 'cumplida');
// Confidencial: aprobar la solicitud confidencial de la semilla (de Elena) con otra gestora
$solConf = $id('SELECT id_solicitud FROM solicitud_traslado WHERE contiene_confidencial = 1 ORDER BY id_solicitud LIMIT 1');
[, $j] = api('10000009', $SOL, ['accion' => 'aprobar', 'id_solicitud' => $solConf]);
$tConf = (int) ($j['id_traslado'] ?? 0);
[, $html] = http('10000003', 'GET', "/Modulo%20Ambulancias/Vista/seguimiento.php?id=$solConf");
prueba('Gestor SIN permiso confidencial ve el traslado pero NO el detalle restringido', str_contains($html, 'solo es visible') && !str_contains($html, 'lote ficticio'));
$antes = (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'confidencial.ver'");
[, $html] = http('10000009', 'GET', "/Modulo%20Ambulancias/Vista/seguimiento.php?id=$solConf");
prueba('Gestora CON permiso confidencial ve el detalle restringido', str_contains($html, 'lote ficticio'));
prueba('La lectura del detalle confidencial quedó auditada', (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'confidencial.ver'") === $antes + 1);
[, $html] = http('10000003', 'GET', '/Modulo%20Ambulancias/Vista/bandeja-aprobacion.php');
prueba('Los listados no muestran el detalle confidencial', !str_contains($html, 'lote ficticio'));
$asig($tConf, $veh('SAM-2468'), '10000007', '10000016', $fh('+8 days', 8), $fh('+8 days', 9));
api('10000007', $TRA, ['accion' => 'iniciar', 'id_traslado' => $tConf]);
[, $j] = api('10000007', $TRA, ['accion' => 'finalizar', 'id_traslado' => $tConf, 'recibido_por_nombre' => '']);
prueba('Traslado confidencial: finalizar sin receptor → rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'quién recibe'));
[, $j] = api('10000007', $TRA, ['accion' => 'finalizar', 'id_traslado' => $tConf, 'recibido_por_nombre' => 'Responsable de Archivo', 'recibido_por_documento' => '9.000.001-1', 'precinto_intacto' => '1', 'conforme' => '1']);
prueba('Traslado confidencial: entrega con receptor y precinto → Finalizado', $j['exito'] === true && (int) uno("SELECT precinto_intacto FROM entrega WHERE id_traslado = $tConf") === 1, json_encode($j));

// =====================================================================
seccion('7. Documentos y repositorio público');
// =====================================================================
$docConf = $id('SELECT id_documento FROM documento WHERE confidencial = 1 LIMIT 1');
$docComun = $id('SELECT id_documento FROM documento WHERE confidencial = 0 AND activo = 1 LIMIT 1');
$token = getenv('SIGSM_TOKEN');
[$c] = http('10000002', 'GET', "$SERV?id=$docConf");
prueba('Lector de documentos NO accede a un PDF confidencial (403)', $c === 403);
[$c, $cuerpo, $cab] = http('10000009', 'GET', "$SERV?id=$docConf&accion=descargar");
prueba('Visor confidencial descarga el PDF confidencial', $c === 200 && str_starts_with($cuerpo, '%PDF'));
prueba('La descarga confidencial quedó auditada', (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'documento.confidencial.descargar' AND id_entidad = :d", [':d' => $docConf]) >= 1);
[$c] = http('anon', 'GET', "$SERV?id=$docConf&t=" . rawurlencode((string) $token));
prueba('Con el token del QR NO se accede a documentos confidenciales', $c === 404);
[$c, $cuerpo] = http('anon', 'GET', "$SERV?id=$docComun&t=" . rawurlencode((string) $token));
prueba('Con el token del QR sí se accede a documentos comunes', $c === 200 && str_starts_with($cuerpo, '%PDF'));
[$c] = http('anon', 'GET', "$SERV?id=$docComun");
prueba('Sin token ni sesión → 403', $c === 403);
[, $html] = http('anon', 'GET', '/Modulo%20Documentacion/Vista/repositorio-publico.php?t=' . rawurlencode((string) $token));
prueba('El repositorio público no lista documentos confidenciales', !str_contains($html, 'CONFIDENCIAL'));
$archivo = uno('SELECT archivo_url FROM documento WHERE id_documento = :d', [':d' => $docComun]);
[$c] = http('anon', 'GET', '/Modulo%20Documentacion/' . str_replace(' ', '%20', (string) $archivo));
prueba('La carpeta de uploads no se sirve directamente (403)', $c === 403);
$tmp = tempnam(sys_get_temp_dir(), 'pdf');
file_put_contents($tmp, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
[$c, $j] = api('10000010', $DOC, ['accion' => 'crear', 'titulo' => 'Doc confidencial no autorizado', 'id_categoria' => 1, 'confidencial' => '1', 'archivo' => new CURLFile($tmp, 'application/pdf', 'a.pdf')]);
prueba('Gestor de documentos comunes NO puede cargar documentos confidenciales (403)', $c === 403);
$txt = tempnam(sys_get_temp_dir(), 'txt');
file_put_contents($txt, '<?php echo 1;');
[, $j] = api('10000010', $DOC, ['accion' => 'crear', 'titulo' => 'No es PDF', 'id_categoria' => 1, 'archivo' => new CURLFile($txt, 'application/pdf', 'falso.pdf')]);
prueba('Un archivo que no es PDF (aunque se declare PDF) es rechazado', $j['exito'] === false && str_contains($j['mensaje'], 'PDF'));
[, $j] = api('10000010', $DOC, ['accion' => 'crear', 'titulo' => 'Instructivo nuevo (prueba)', 'id_categoria' => 1, 'archivo' => new CURLFile($tmp, 'application/pdf', 'nuevo.pdf')]);
prueba('Gestor de documentos carga un PDF común', $j['exito'] === true);

// =====================================================================
seccion('8. Encuestas: filtros temporales y anonimato');
// =====================================================================
$m = new EncuestaModelo();
$anio = (int) date('Y') - 1;
$sumaMeses = 0;
for ($mes = 1; $mes <= 12; $mes++) {
    $p = EncuestaModelo::periodo(['tipo' => 'mes', 'mes' => sprintf('%d-%02d', $anio, $mes)]);
    $sumaMeses += $m->resumen(['desde' => $p['desde'], 'hasta' => $p['hasta']])['total'];
}
$p = EncuestaModelo::periodo(['tipo' => 'anio', 'anio' => (string) $anio]);
$totalAnio = $m->resumen(['desde' => $p['desde'], 'hasta' => $p['hasta']])['total'];
prueba("La suma de los 12 meses de $anio coincide con el total anual ($totalAnio)", $sumaMeses === $totalAnio && $totalAnio > 0, "$sumaMeses vs $totalAnio");
$directo = (int) uno('SELECT COUNT(*) FROM encuesta_documento WHERE YEAR(fecha_hora) = :a', [':a' => $anio]);
prueba('El total anual coincide con un recuento SQL independiente', $directo === $totalAnio);
$docEnc = $id('SELECT id_documento FROM documento WHERE confidencial = 0 LIMIT 1');
$catEnc = $id('SELECT id_categoria FROM documento WHERE id_documento = :d', [':d' => $docEnc]);
$pdo->prepare('INSERT INTO encuesta_documento (id_documento, id_categoria, calificacion_acceso, utilidad, fecha_hora) VALUES (:d, :c, 5, :u, :f)')
    ->execute([':d' => $docEnc, ':c' => $catEnc, ':u' => 'si', ':f' => '2025-12-28 23:59:59']);
$pdo->prepare('INSERT INTO encuesta_documento (id_documento, id_categoria, calificacion_acceso, utilidad, fecha_hora) VALUES (:d, :c, 1, :u, :f)')
    ->execute([':d' => $docEnc, ':c' => $catEnc, ':u' => 'no', ':f' => '2025-12-29 00:00:00']);
$w52 = EncuestaModelo::periodo(['tipo' => 'semana', 'semana' => '2025-W52']);
$w01 = EncuestaModelo::periodo(['tipo' => 'semana', 'semana' => '2026-W01']);
prueba('Semana ISO 2026-W01 empieza el lunes 29/12/2025', $w01['desde']->format('Y-m-d') === '2025-12-29' && $w52['hasta']->format('Y-m-d') === '2025-12-29');
$en52 = (int) uno("SELECT COUNT(*) FROM encuesta_documento WHERE fecha_hora >= '2025-12-22' AND fecha_hora < '2025-12-29' AND fecha_hora = '2025-12-28 23:59:59'");
$r52 = $m->resumen(['desde' => $w52['desde'], 'hasta' => $w52['hasta']])['total'];
$r01 = $m->resumen(['desde' => $w01['desde'], 'hasta' => $w01['hasta']])['total'];
$sql52 = (int) uno("SELECT COUNT(*) FROM encuesta_documento WHERE fecha_hora >= '2025-12-22' AND fecha_hora < '2025-12-29'");
$sql01 = (int) uno("SELECT COUNT(*) FROM encuesta_documento WHERE fecha_hora >= '2025-12-29' AND fecha_hora < '2026-01-05'");
prueba('Respuestas en el borde domingo 23:59:59 / lunes 00:00 caen en semanas distintas', $en52 === 1 && $r52 === $sql52 && $r01 === $sql01);
prueba('No existe ninguna columna identificatoria en encuesta_documento',
    (int) uno("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'encuesta_documento' AND column_name REGEXP 'ip|usuario|sesion|cedula|email'") === 0);
[, $html] = http('10000011', 'GET', '/Modulo%20Encuestas/Vista/resultados-encuestas.php?tipo=semana&semana=2025-W52&documento=' . $docEnc);
prueba('Con pocas respuestas en el período el promedio no se muestra («Datos insuficientes»)', str_contains($html, 'Datos insuficientes'));
foreach (['tipo=anio&anio=' . $anio, 'tipo=mes&mes=' . date('Y-m'), 'tipo=semana&semana=' . date('o-\WW'), 'tipo=rango&desde=' . date('Y-m-d', strtotime('-90 days')) . '&hasta=' . date('Y-m-d')] as $q) {
    [$c, $html] = http('10000011', 'GET', '/Modulo%20Encuestas/Vista/resultados-encuestas.php?' . $q);
    prueba("Estadísticas con filtro $q responden con datos", $c === 200 && str_contains($html, 'Respuestas') && !str_contains($html, 'Fatal'));
}
// Encuesta pública de punta a punta
[, $html] = http('paciente', 'GET', "/Modulo%20Encuestas/Vista/encuesta.php?id=$docEnc&t=" . rawurlencode((string) $token));
preg_match('/name="csrf" value="([a-f0-9]+)"/', $html, $mm);
$antes = (int) uno('SELECT COUNT(*) FROM encuesta_documento');
[, $cuerpo] = http('paciente', 'POST', '/Modulo%20Encuestas/Controlador/procesar-encuesta.php', ['t' => $token, 'csrf' => $mm[1] ?? '', 'id_documento' => $docEnc, 'calificacion_acceso' => 4, 'utilidad' => 'si', 'comentarios' => 'Prueba automática']);
prueba('Un paciente responde la encuesta desde el QR', (json_decode($cuerpo, true)['exito'] ?? false) && (int) uno('SELECT COUNT(*) FROM encuesta_documento') === $antes + 1);
prueba('La respuesta guarda la categoría del documento (copia histórica)', (int) uno('SELECT id_categoria FROM encuesta_documento ORDER BY id_encuesta DESC LIMIT 1') === $catEnc);
api('10000012', '/Modulo%20Encuestas/Controlador/procesar-gestion-encuestas.php', ['accion' => 'habilitar', 'id_documento' => $docEnc, 'habilitada' => '0']);
[$c] = http('paciente2', 'GET', "/Modulo%20Encuestas/Vista/encuesta.php?id=$docEnc&t=" . rawurlencode((string) $token));
prueba('Con la encuesta deshabilitada por el administrador de encuestas, el formulario no está disponible', $c === 404);
api('10000012', '/Modulo%20Encuestas/Controlador/procesar-gestion-encuestas.php', ['accion' => 'habilitar', 'id_documento' => $docEnc, 'habilitada' => '1']);

// =====================================================================
seccion('9. Administración: revocación inmediata y prevención de escalamiento');
// =====================================================================
login('10000002');
[$c] = http('10000002', 'GET', '/Modulo%20Ambulancias/Vista/mis-solicitudes.php');
[, $j] = api('10000001', $USU, ['accion' => 'suspender', 'id_usuario' => idUsuario('10000002'), 'motivo' => 'Prueba de revocación inmediata']);
[$c2, , $cab] = http('10000002', 'GET', '/Modulo%20Ambulancias/Vista/mis-solicitudes.php');
prueba('Usuario suspendido con sesión abierta pierde el acceso en el siguiente request', $c === 200 && $c2 === 302, "antes=$c después=$c2 " . json_encode($j));
[$c3] = api('10000002', $SOL, ['accion' => 'crear']);
prueba('…y sus llamadas a la API reciben 401', $c3 === 401 || $c3 === 403);
api('10000001', $USU, ['accion' => 'reactivar', 'id_usuario' => idUsuario('10000002')]);
login('10000002');
$asigSol = $id("SELECT ur.id_asignacion FROM usuario_rol ur INNER JOIN rol r ON r.id_rol = ur.id_rol WHERE r.codigo = 'SOLICITANTE' AND ur.id_usuario = :u AND ur.fecha_revocacion IS NULL", [':u' => idUsuario('10000002')]);
[, $j] = api('10000001', $USU, ['accion' => 'revocar', 'id_asignacion' => $asigSol, 'motivo' => 'Prueba de revocación de rol']);
[$c] = http('10000002', 'GET', '/Modulo%20Ambulancias/Vista/form-traslado.php');
prueba('Al revocar un rol, la sesión abierta pierde ese permiso de inmediato', ($j['exito'] ?? false) && $c === 403, json_encode($j) . " código=$c");
[, $j] = api('10000001', $USU, ['accion' => 'otorgar', 'id_usuario' => idUsuario('10000002'), 'id_rol' => $id("SELECT id_rol FROM rol WHERE codigo = 'SOLICITANTE'"), 'motivo' => 'Restituir']);
[$c] = http('10000002', 'GET', '/Modulo%20Ambulancias/Vista/form-traslado.php');
prueba('Al otorgar el rol, el permiso vuelve sin cerrar sesión', ($j['exito'] ?? false) && $c === 200);
[, $j] = api('10000001', $USU, ['accion' => 'otorgar', 'id_usuario' => idUsuario('10000001'), 'id_rol' => $id("SELECT id_rol FROM rol WHERE codigo = 'GESTOR_FLOTA'")]);
prueba('Un administrador NO puede modificar sus propias asignaciones', ($j['exito'] ?? true) === false && str_contains($j['mensaje'], 'propias'));
$idJefa = idUsuario('10000013');
$pdo->prepare("INSERT INTO rol_permiso (id_rol, id_permiso, alcance) SELECT r.id_rol, p.id_permiso, 'area' FROM rol r, permiso p WHERE r.codigo = 'GESTOR_USUARIOS_AREA' AND p.codigo = 'admin.asignacion.gestionar'")->execute();
$pdo->exec('UPDATE usuario SET version_permisos = version_permisos + 1');
[, $j] = api('10000013', $USU, ['accion' => 'otorgar', 'id_usuario' => idUsuario('10000008'), 'id_rol' => 1, 'id_area' => $id("SELECT id_area FROM area WHERE nombre LIKE 'Enfermer%'")]);
prueba('Con alcance de área NO se puede otorgar un rol administrativo (Administrador general)', ($j['exito'] ?? true) === false && str_contains($j['mensaje'], 'administrativo'), json_encode($j));
[, $j] = api('10000013', $USU, ['accion' => 'otorgar', 'id_usuario' => idUsuario('10000008'), 'id_rol' => $id("SELECT id_rol FROM rol WHERE codigo = 'LECTOR_DOCUMENTOS'")]);
prueba('Con alcance de área NO se puede otorgar un rol sin limitarlo al área', ($j['exito'] ?? true) === false && str_contains($j['mensaje'], 'área'));
$pdo->exec("DELETE rp FROM rol_permiso rp INNER JOIN rol r ON r.id_rol = rp.id_rol INNER JOIN permiso p ON p.id_permiso = rp.id_permiso WHERE r.codigo = 'GESTOR_USUARIOS_AREA' AND p.codigo = 'admin.asignacion.gestionar'");
[$c, $j] = api('10000001', $ROL, ['accion' => 'permiso', 'id_rol' => 1, 'id_permiso' => $id("SELECT id_permiso FROM permiso WHERE codigo = 'admin.rol.gestionar'"), 'alcance' => '']);
prueba('No se puede quitar al Administrador general un permiso esencial (409)', $c === 409);
[, $j] = api('10000013', $USU, ['accion' => 'suspender', 'id_usuario' => idUsuario('10000008'), 'motivo' => 'Prueba de jefatura de enfermería']);
prueba('La jefa de enfermería suspende a un usuario de su área', ($j['exito'] ?? false) === true, json_encode($j));
api('10000013', $USU, ['accion' => 'reactivar', 'id_usuario' => idUsuario('10000008')]);
// Delegación temporal vencida: no otorga permisos
$idAcomp = idUsuario('10000016');
$pdo->prepare("INSERT INTO usuario_rol (id_usuario, id_rol, vigente_desde, vigente_hasta, motivo) SELECT :u, id_rol, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 1 DAY, 'delegación vencida (prueba)' FROM rol WHERE codigo = 'ANALISTA_ENCUESTAS'")->execute([':u' => $idAcomp]);
$calc = Autorizacion::calcular($idAcomp, null);
prueba('Una delegación vencida no otorga permisos', !isset($calc['permisos']['encuestas.estadisticas.ver']));
$pdo->prepare("INSERT INTO usuario_rol (id_usuario, id_rol, vigente_hasta, motivo) SELECT :u, id_rol, NOW() + INTERVAL 1 DAY, 'delegación vigente (prueba)' FROM rol WHERE codigo = 'ANALISTA_ENCUESTAS'")->execute([':u' => $idAcomp]);
$calc = Autorizacion::calcular($idAcomp, null);
prueba('Una delegación vigente sí otorga sus permisos y avisa cuándo recalcular', isset($calc['permisos']['encuestas.estadisticas.ver']) && $calc['recalcular_en'] !== null);
$calc = Autorizacion::calcular(idUsuario('10000004'), null);
prueba('Rol asignado «limitado a un área» reduce el alcance global a esa área',
    ($calc['permisos']['traslados.solicitud.aprobar']['alcance'] ?? '') === 'area' && count($calc['permisos']['traslados.solicitud.aprobar']['areas']) === 1);

// =====================================================================
seccion('10. Seguridad de la plataforma');
// =====================================================================
foreach (['/database/migrar.php', '/database/datos-prueba/usuarios-prueba.php', '/.git/config', '/entorno-v2/.env', '/pruebas/pruebas-integracion.php', '/docker/php/sigsm.ini', '/README.md'] as $ruta) {
    [$c] = http('anon', 'GET', $ruta);
    prueba("Ruta interna $ruta no se sirve ($c)", $c === 403 || $c === 404);
}
[, , $cab] = http('cookie-nueva', 'GET', '/index.php');
prueba('Cabeceras de seguridad presentes (nosniff, frame-options)', stripos($cab, 'x-content-type-options: nosniff') !== false && stripos($cab, 'x-frame-options') !== false);
prueba('Cookie de sesión HttpOnly y SameSite', (bool) preg_match('/set-cookie: sigsm_sesion=[^\r\n]*httponly/i', $cab) && (bool) preg_match('/set-cookie: sigsm_sesion=[^\r\n]*samesite=lax/i', $cab), trim((string) preg_replace('/^(?!set-cookie).*$/mi', '', $cab)));
$filtra = array_filter($respuestasCrudas, static fn ($r) => preg_match('/SQLSTATE|PDOException|Stack trace|\.php on line/i', (string) $r));
prueba('Ninguna respuesta de toda la corrida expuso SQL ni trazas internas', $filtra === [], count($filtra) . ' respuestas con detalles internos');
[, $j] = api('10000003', $SOL, ['accion' => 'aprobar', 'id_solicitud' => '1 OR 1=1']);
prueba('Identificadores manipulados se rechazan sin error interno', ($j['exito'] ?? true) === false && !isset($j['crudo']));
prueba('El usuario de la aplicación no puede borrar la auditoría', (function () use ($pdo) {
    try {
        $pdo->exec('DELETE FROM auditoria WHERE 1 = 0');
        return false;
    } catch (PDOException $e) {
        return str_contains($e->getMessage(), 'denied');
    }
})());
prueba('El usuario de la aplicación no puede alterar el esquema', (function () use ($pdo) {
    try {
        $pdo->exec('ALTER TABLE usuario ADD COLUMN x INT');
        return false;
    } catch (PDOException $e) {
        return str_contains($e->getMessage(), 'denied');
    }
})());

// ======================================================================
seccion('11. Paginación en servidor y límites de fechas');
foreach (['10000011', '10000012', '10000003', '10000001', '10000005'] as $c) {
    login($c);
}
$GE = '/Modulo%20Encuestas/Vista/gestion-encuestas.php';
$visibles = (int) uno('SELECT COUNT(*) FROM encuesta_documento e WHERE e.comentario IS NOT NULL AND e.comentario_oculto = 0 AND e.fecha_hora >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)');
[$c, $html] = http('10000011', 'GET', $GE);
$items = substr_count($html, 'class="comentario-item');
prueba('Comentarios: la primera página trae como máximo 10', $c === 200 && $items === min(10, $visibles), "$items de $visibles");
prueba('Comentarios: se informa el total y la cantidad de páginas', str_contains($html, 'Mostrando 1–' . min(10, $visibles) . " de $visibles comentarios") && str_contains($html, 'Página 1 de ' . max(1, (int) ceil($visibles / 10))));
[$c, $html] = http('10000011', 'GET', $GE . '?p=999999');
prueba('Comentarios: una página inexistente se acota a la última', $c === 200 && str_contains($html, 'Página ' . max(1, (int) ceil($visibles / 10)) . ' de'));
$ok = true;
foreach (['abc', '-1', '0', '1 OR 1=1', '99999999999'] as $pm) {
    [$c, $html] = http('10000011', 'GET', $GE . '?p=' . rawurlencode($pm));
    $ok = $ok && $c === 200 && (str_contains($html, 'Página 1 de') || str_contains($html, 'Página ' . max(1, (int) ceil($visibles / 10)) . ' de'));
}
prueba('Comentarios: parámetros de página manipulados no generan errores', $ok);
$docCom = (int) uno('SELECT id_documento FROM encuesta_documento WHERE comentario IS NOT NULL GROUP BY id_documento ORDER BY COUNT(*) DESC LIMIT 1');
[, $html] = http('10000012', 'GET', $GE . '?documento=' . $docCom . '&ocultos=1');
prueba('Comentarios: los enlaces de página conservan los filtros', $docCom > 0 && (!str_contains($html, 'rel="next"') || (bool) preg_match('/href="\?[^"]*documento=' . $docCom . '[^"]*ocultos=1[^"]*p=2"/', html_entity_decode($html))));
[, $html] = http('10000011', 'GET', $GE . '?documento=' . $docCom);
$porDoc = (int) uno('SELECT COUNT(*) FROM encuesta_documento WHERE id_documento = :d AND comentario IS NOT NULL AND comentario_oculto = 0 AND fecha_hora >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)', [':d' => $docCom]);
prueba('Comentarios: el filtro por documento se aplica en SQL', str_contains($html, "de $porDoc comentarios") || ($porDoc === 0 && str_contains($html, 'Sin resultados')));
$plan = $pdo->query("EXPLAIN SELECT e.id_encuesta FROM encuesta_documento e WHERE e.tiene_comentario = 1 AND e.comentario_oculto = 0 AND e.fecha_hora >= '2025-01-01' ORDER BY e.fecha_hora DESC LIMIT 10")->fetch();
prueba('Comentarios: la consulta usa un índice (no recorre toda la tabla)', in_array($plan['type'] ?? 'ALL', ['range', 'ref', 'index'], true) && !empty($plan['key']), json_encode($plan));

$HI = '/Modulo%20Ambulancias/Vista/historial-traslados.php';
[$c, $html] = http('10000003', 'GET', $HI . '?desde=0001-01-01&hasta=9999-12-31');
$inicio = Fechas::inicioSistema()->format('Y-m-d');
prueba('Historial: un «desde» del año 1 se acota al inicio del sistema', $c === 200 && str_contains($html, 'name="desde" value="' . $inicio . '"'));
prueba('Historial: un «hasta» lejano se acota a un año adelante', str_contains($html, 'name="hasta" value="' . Fechas::maximoFuturo()->format('Y-m-d') . '"'));
prueba('Historial: los selectores tienen min y max', str_contains($html, 'min="' . $inicio . '"') && str_contains($html, 'max="' . Fechas::maximoFuturo()->format('Y-m-d') . '"'));
[$c, $html] = http('10000003', 'GET', $HI . '?desde=2026-02-31');
prueba('Historial: una fecha imposible (31/02) se descarta', $c === 200 && !str_contains($html, '2026-02-31') && !str_contains($html, '2026-03-03"'));
[, $html] = http('10000003', 'GET', $HI . '?desde=' . $inicio);
prueba('Historial: se pagina de a 25 filas', substr_count($html, '<tr>') - 1 <= 25 && str_contains($html, 'Página 1 de'));
[$c, $html] = http('10000001', 'GET', '/Modulo%20Administracion/Vista/auditoria.php?desde=2026-12-31&hasta=2999-01-01');
prueba('Auditoría: rango futuro e invertido se corrige a fechas válidas', $c === 200 && str_contains($html, 'name="hasta" value="' . date('Y-m-d') . '"') && !str_contains($html, '2999'));
[$c, $html] = http('10000011', 'GET', '/Modulo%20Encuestas/Vista/resultados-encuestas.php?tipo=anio&anio=0001');
prueba('Estadísticas: el año 1 se acota al primer año del sistema', $c === 200 && str_contains($html, 'Año ' . Fechas::inicioSistema()->format('Y')));
[$c, $html] = http('10000011', 'GET', '/Modulo%20Encuestas/Vista/resultados-encuestas.php?tipo=mes&mes=0001-01');
prueba('Estadísticas: un mes anterior al sistema se acota', $c === 200 && str_contains($html, 'Mes ' . Fechas::inicioSistema()->format('m/Y')));
$movilX = (int) uno("SELECT id_vehiculo FROM vehiculo WHERE activo = 1 ORDER BY id_vehiculo DESC LIMIT 1");
[, $j] = api('10000005', $FLO, ['accion' => 'indisponibilidad', 'id_vehiculo' => $movilX, 'inicio' => '0001-01-01T09:00', 'fin' => '0001-01-01T10:00', 'motivo' => 'mantenimiento']);
prueba('Flota: el servidor rechaza una franja en el año 1', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'deben estar entre'), (string) ($j['mensaje'] ?? ''));
[, $j] = api('10000005', $FLO, ['accion' => 'indisponibilidad', 'id_vehiculo' => $movilX, 'inicio' => '2026-02-30T09:00', 'fin' => '2026-02-30T10:00', 'motivo' => 'mantenimiento']);
prueba('Flota: el servidor rechaza una fecha imposible', ($j['exito'] ?? true) === false);
$sol = idUsuario('10000002');
[, $j] = api('10000001', $USU, ['accion' => 'otorgar', 'id_usuario' => $sol, 'id_rol' => (int) uno("SELECT id_rol FROM rol WHERE codigo = 'LECTOR_DOCUMENTOS'"), 'vigente_hasta' => '9999-12-31T10:00', 'motivo' => 'prueba de límites']);
prueba('Roles: una vigencia en el año 9999 se rechaza en servidor', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'vigencia'), (string) ($j['mensaje'] ?? ''));

// ======================================================================
seccion('12. Funcionario (solicitante): búsqueda y consulta dentro de su alcance');
login('10000002');
$MS = '/Modulo%20Ambulancias/Vista/mis-solicitudes.php';
$yoSol = idUsuario('10000002');
$propia = (int) uno('SELECT id_solicitud FROM solicitud_traslado WHERE id_usuario_solicita = :u ORDER BY id_solicitud DESC LIMIT 1', [':u' => $yoSol]);
$ajena = (int) uno('SELECT id_solicitud FROM solicitud_traslado WHERE id_usuario_solicita <> :u ORDER BY id_solicitud DESC LIMIT 1', [':u' => $yoSol]);
$codigo = static fn (int $i): string => sprintf('SOL-%05d', $i);
[$c, $html] = http('10000002', 'GET', $MS);
prueba('Mis solicitudes muestra el buscador (texto, tipo y fechas)', $c === 200 && str_contains($html, 'name="texto"') && str_contains($html, 'name="tipo"') && str_contains($html, 'name="desde"'));
[$c, $html] = http('10000002', 'GET', $MS . '?texto=' . $codigo($propia));
prueba('Buscar por código encuentra una solicitud propia', $propia > 0 && $c === 200 && str_contains($html, $codigo($propia)) && str_contains($html, 'de 1 solicitud'));
[$c, $html] = http('10000002', 'GET', $MS . '?texto=' . $codigo($ajena));
prueba('Buscar el código de una solicitud ajena no la muestra', $ajena > 0 && $c === 200 && !str_contains($html, $codigo($ajena) . '<') && str_contains($html, 'Ninguna de sus solicitudes coincide'));
$propias = (int) uno('SELECT COUNT(*) FROM solicitud_traslado WHERE id_usuario_solicita = :u', [':u' => $yoSol]);
[$c, $html] = http('10000002', 'GET', $MS . '?texto=%25');
prueba('Un comodín (%) no amplía el alcance', $c === 200 && str_contains($html, "de $propias solicitud"));
[$c, $html] = http('10000002', 'GET', $MS . '?desde=2026-02-31&hasta=0001-01-01');
prueba('Fechas imposibles o fuera de límites se descartan', $c === 200 && str_contains($html, 'name="desde" value=""') && str_contains($html, 'name="hasta" value=""'));
[$c, $html] = http('10000002', 'GET', $MS . '?desde=2026-12-31&hasta=2025-01-01');
prueba('Un rango invertido se ordena', $c === 200 && str_contains($html, 'name="desde" value="2025-01-01"') && str_contains($html, 'name="hasta" value="2026-12-31"'));
// (Las estadísticas no se incluyen: la semilla le delega temporalmente «Analista de encuestas» a este usuario.)
$ok = true;
$abiertas = [];
foreach (['/Modulo%20Ambulancias/Vista/bandeja-aprobacion.php', '/Modulo%20Ambulancias/Vista/planificacion.php', '/Modulo%20Ambulancias/Vista/historial-traslados.php',
          '/Modulo%20Flota/Vista/flota.php', '/Modulo%20Administracion/Vista/usuarios.php', '/Modulo%20Administracion/Vista/auditoria.php',
          '/Modulo%20Documentacion/Vista/documentacion-confidencial.php', '/Modulo%20Documentacion/Vista/cargar-documento.php'] as $r) {
    [$c] = http('10000002', 'GET', $r);
    if (!in_array($c, [302, 403], true)) {
        $ok = false;
        $abiertas[] = basename($r) . "=$c";
    }
}
prueba('El funcionario no abre pantallas de gestión, administración ni confidenciales', $ok, implode(', ', $abiertas));
[$c, $html] = http('10000002', 'GET', '/Modulo%20Documentacion/Vista/panel-documentacion.php');
prueba('El funcionario consulta y busca en la documentación común', $c === 200 && str_contains($html, 'buscadorDocumentos'));

// ======================================================================
seccion('13. Observaciones del equipo (2.0.5): filtros en tiempo real, detalle en ventana, estadísticas y textos');
foreach (['10000001', '10000002', '10000003', '10000005', '10000011', '10000012'] as $c) {
    login($c);
}
$conVivo = static fn (string $html, string $form, string $destino): bool => (bool) preg_match('/<form[^>]*id="' . $form . '"[^>]*data-filtro-vivo="[^"]*' . $destino . '/', $html) && str_contains($html, 'id="' . $destino . '"') && str_contains($html, 'data-limpiar-filtros="' . $form . '"');
[$c, $html] = http('10000001', 'GET', '/Modulo%20Administracion/Vista/usuarios.php');
prueba('Usuarios: filtro en tiempo real y «Limpiar filtros»', $c === 200 && $conVivo($html, 'filtrosUsuarios', 'resultadosUsuarios'));
$todos = (int) uno("SELECT COUNT(*) FROM usuario");
[, $html] = http('10000001', 'GET', '/Modulo%20Administracion/Vista/usuarios.php?q=Analista');
prueba('Usuarios: la búsqueda por nombre filtra en el servidor', str_contains($html, 'Analista') && !str_contains($html, "$todos usuario(s)") && preg_match('/(\d+) usuario\(s\)/', $html, $m) && (int) $m[1] >= 1 && (int) $m[1] < $todos);
[, $html] = http('10000001', 'GET', '/Modulo%20Administracion/Vista/usuarios.php');
prueba('Usuarios: sin filtros vuelve al listado completo', str_contains($html, "$todos usuario(s)"));
[$c] = http('10000002', 'GET', '/Modulo%20Administracion/Vista/usuarios.php?q=a');
prueba('Usuarios: el pedido parcial respeta permisos (solicitante → 403)', $c === 403);
[$c, $html] = http('10000003', 'GET', '/Modulo%20Ambulancias/Vista/bandeja-aprobacion.php');
prueba('Bandeja: filtro en tiempo real', $c === 200 && $conVivo($html, 'filtrosBandeja', 'resultadosBandeja'));
prueba('Bandeja: «Ver detalle» abre en ventana (data-detalle-modal)', substr_count($html, 'data-detalle-modal') === substr_count($html, '>Ver detalle<') && substr_count($html, '>Ver detalle<') > 0);
[$c, $html] = http('10000003', 'GET', '/Modulo%20Ambulancias/Vista/historial-traslados.php');
prueba('Historial: filtro en tiempo real (la exportación CSV se actualiza con los filtros)', $c === 200 && $conVivo($html, 'filtrosHistorial', 'resultadosHistorial') && str_contains($html, 'id="exportarHistorial"'));
[$c, $html] = http('10000002', 'GET', '/Modulo%20Ambulancias/Vista/mis-solicitudes.php');
prueba('Mis solicitudes: filtro en tiempo real', $c === 200 && $conVivo($html, 'filtrosSolicitudes', 'resultadosSolicitudes'));
$html = http('10000002', 'GET', '/Modulo%20Ambulancias/Vista/form-traslado.php')[1];
prueba('Formulario de solicitud: «Enviar solicitud» al final (sin tarjeta «Resumen» desde 2.0.6)', substr_count($html, 'Enviar solicitud') === 1 && str_contains($html, 'class="envio-final"') && !str_contains($html, 'summary-card'));
[$c, $html] = http('10000012', 'GET', '/Modulo%20Encuestas/Vista/gestion-encuestas.php');
prueba('Comentarios: filtro en tiempo real y paginación dentro de la lista', $c === 200 && $conVivo($html, 'filtrosComentarios', 'listaComentarios') && (bool) preg_match('/id="listaComentarios".*paginacion-servidor/s', $html));
[$c, $html] = http('10000011', 'GET', '/Modulo%20Encuestas/Vista/resultados-encuestas.php?tipo=anio&anio=' . date('Y'));
prueba('Estadísticas: período con 4 botones y «Personalizado»', $c === 200 && substr_count($html, 'name="tipo" value=') === 4 && str_contains($html, '<span>Personalizado</span>') && !str_contains($html, 'Período personalizado'));
prueba('Estadísticas: filtro en tiempo real', $conVivo($html, 'formPeriodo', 'resultadosEstadisticas'));
$escala = (bool) preg_match_all('/relleno escala-([1-5])/', $html, $m);
prueba('Estadísticas: escala de 5 colores en estrellas y utilidad', !$escala ? str_contains($html, 'Datos insuficientes') : count(array_unique($m[1])) === 5 && count($m[1]) === 10);
prueba('Estadísticas: el porcentaje «Útil» no se separa del número', !preg_match('/<td>\d+ %<\/td>/', $html) && ((bool) preg_match('/class="sin-corte">\d+&nbsp;%/', $html) || str_contains($html, 'class="sin-corte"><span class="texto-pequeno">insuficiente')));
[, $html] = http('10000011', 'GET', '/Modulo%20Encuestas/Vista/resultados-encuestas.php?tipo=rango&desde=2026-03-01&hasta=2026-01-01');
prueba('Estadísticas: rango personalizado invertido se corrige (servidor)', str_contains($html, 'value="2026-01-01"') && str_contains($html, 'value="2026-03-01"'));
[, $html] = http('10000003', 'GET', '/Modulo%20Ambulancias/Vista/planificacion.php');
prueba('Planificación: íconos rojo, verde y azul', (bool) preg_match('/Por asignar.*bg-error-light.*Asignados.*bg-verde.*En curso.*bg-azul/s', $html));
[, $html] = http('10000005', 'GET', '/Modulo%20Flota/Vista/flota.php');
prueba('Flota: «Disponibles ahora» con ícono verde', (bool) preg_match('/Disponibles ahora<\/h3><div class="kpi-icon-container bg-verde"/', $html));
prueba('Documentación: tarjetas con columnas de al menos 340 px', str_contains((string) file_get_contents(dirname(__DIR__) . '/Modulo Documentacion/Vista/assets/css/panel-documentacion.css'), 'minmax(min(100%, 340px), 1fr)'));
require_once dirname(__DIR__) . '/database/datos-prueba/textos-neutros.php';
$antesAud = (int) uno('SELECT COUNT(*) FROM auditoria');
$sim = neutralizarTextos($pdo, false);
prueba('Textos neutros: la simulación detecta textos «de ejemplo» y no modifica nada', isset($sim['cambios']['documento.descripcion']) && (int) uno("SELECT COUNT(*) FROM documento WHERE descripcion LIKE '%de ejemplo%'") > 0);
$r1 = neutralizarTextos($pdo, true);
$r2 = neutralizarTextos($pdo, true);
prueba('Textos neutros: aplicados, idempotentes y sin tocar la auditoría', $r1['cambios'] !== [] && $r2['cambios'] === [] && (int) uno("SELECT COUNT(*) FROM documento WHERE descripcion LIKE '%de ejemplo%'") === 0 && (int) uno('SELECT COUNT(*) FROM auditoria') === $antesAud && !array_key_exists('auditoria.motivo', $r1['cambios']));

// ======================================================================
seccion('14. Versión 2.0.6: matriz de permisos, nueva solicitud, calendario, edición previa a la aprobación y filtros');
foreach (['10000001', '10000002', '10000003', '10000004', '10000005', '10000010'] as $c) {
    login($c);
}
[$c, $html] = http('10000001', 'GET', '/Modulo%20Administracion/Vista/roles.php');
$grupos = (int) uno('SELECT COUNT(DISTINCT id_modulo) FROM permiso');
prueba('Roles: matriz con encabezado y primera columna fijos (celda de módulo propia)', $c === 200 && str_contains($html, 'matriz-contenedor') && str_contains($html, '<th class="celda-fija" scope="col">Permiso</th>')
    && substr_count($html, 'scope="rowgroup"') === $grupos && substr_count($html, 'scope="row"') === (int) uno('SELECT COUNT(*) FROM permiso'));
[$c, $html] = http('10000002', 'GET', '/Modulo%20Ambulancias/Vista/form-traslado.php');
prueba('Nueva solicitud: sin «Resumen», en una columna centrada y con solicitante y área visibles', $c === 200 && str_contains($html, 'contenedor-solicitud') && !str_contains($html, 'col-side') && str_contains($html, 'datos-solicitante'));
prueba('Calendario en español cargado en las pantallas con fechas', str_contains(http('10000003', 'GET', '/Modulo%20Ambulancias/Vista/historial-traslados.php')[1], 'calendario.js?v=2.0.6') && str_contains($html, 'calendario.js?v=2.0.6'));
[, $html] = http('10000005', 'GET', '/Modulo%20Flota/Vista/flota.php');
prueba('Flota: «Agenda del día» filtra en tiempo real', (bool) preg_match('/id="filtrosAgenda" data-filtro-vivo="agendaDia"/', $html) && str_contains($html, 'id="agendaDia"'));
[, $html] = http('10000010', 'GET', '/Modulo%20Documentacion/Vista/cargar-documento.php');
$filasDoc = substr_count($html, '<tr data-busqueda=');
prueba('Carga de documentos: el buscador indexa cada fila del listado', $filasDoc > 0 && $filasDoc === substr_count($html, 'data-doc='), "filas=$filasDoc botones=" . substr_count($html, 'data-doc='));

// --- Modificación previa a la aprobación
$nueva = static function (string $perfil) use ($base, $tipo, $SOL): int {
    [, $j] = api($perfil, $SOL, ['fecha_hora' => (new DateTimeImmutable('+6 days'))->setTime(10, 0)->format('Y-m-d\TH:i')] + $base + ['id_tipo_traslado' => $tipo('MEDICAMENTOS'), 'detalle_carga' => 'Insumos para prueba de edición']);
    return (int) ($j['id_solicitud'] ?? 0);
};
$sx = $nueva('10000002');
prueba('Edición: hay una solicitud pendiente nueva para probar', $sx > 0);
$prioAlta = (int) uno("SELECT id_prioridad FROM prioridad WHERE codigo = 'ALTA'");
$fhNueva = (new DateTimeImmutable('+8 days'))->setTime(14, 30)->format('Y-m-d\TH:i');
$mod = ['accion' => 'modificar', 'id_solicitud' => $sx, 'id_prioridad' => $prioAlta, 'fecha_hora' => $fhNueva, 'detalle_carga' => 'Insumos para prueba de edición (corregido)',
        'observaciones' => 'Llevar en conservadora', 'origen_modo' => 'actual', 'destino_modo' => 'actual', 'motivo' => 'Se coordinó otro horario con el servicio'];
[$c] = api('10000002', $SOL, $mod);
prueba('Edición: el solicitante (sin permiso de aprobar) recibe 403 por petición directa', $c === 403);
[$c] = api('10000004', $SOL, $mod);
prueba('Edición: la gestora de otra área no la alcanza (404)', $c === 404);
[, $j] = api('10000003', $SOL, ['motivo' => ''] + $mod);
prueba('Edición: el motivo es obligatorio', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'motivo'));
[, $j] = api('10000003', $SOL, ['fecha_hora' => (new DateTimeImmutable('-2 days'))->format('Y-m-d\TH:i')] + $mod);
prueba('Edición: una fecha en el pasado se rechaza', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'pasado'));
[, $j] = api('10000003', $SOL, ['fecha_hora' => '2026-02-31T10:00'] + $mod);
prueba('Edición: una fecha imposible se rechaza', ($j['exito'] ?? true) === false);
[, $j] = api('10000003', $SOL, ['id_prioridad' => 999999] + $mod);
prueba('Edición: una prioridad inexistente se rechaza', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'prioridad'));
[, $j] = api('10000003', $SOL, ['destino_modo' => 'institucional', 'id_destino' => $inst('Hospital de Clínicas - Piso 8')] + $mod);
prueba('Edición: origen y destino iguales se rechazan', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'mismo lugar'));
$antesSol = (int) uno('SELECT COUNT(*) FROM solicitud_traslado');
$antesTr = (int) uno('SELECT COUNT(*) FROM traslado');
$antesCi = uno('SELECT ci_paciente FROM solicitud_traslado WHERE id_solicitud = :s', [':s' => $sx]);
[, $j] = api('10000003', $SOL, $mod + ['id_tipo_traslado' => $tipo('PACIENTE'), 'ci_paciente' => '12345678', 'id_usuario_solicita' => idUsuario('10000003')]);
prueba('Edición: el gestor guarda los cambios', ($j['exito'] ?? false) === true, json_encode($j, JSON_UNESCAPED_UNICODE));
$fila = $pdo->query("SELECT s.*, e.codigo AS est FROM solicitud_traslado s JOIN estado_solicitud e ON e.id_estado_solicitud = s.id_estado_solicitud WHERE id_solicitud = $sx")->fetch();
prueba('Edición: se guardan prioridad, fecha, carga y observaciones', (int) $fila['id_prioridad'] === $prioAlta && substr($fila['fecha_hora_solicitada'], 0, 16) === str_replace('T', ' ', $fhNueva)
    && $fila['detalle_carga'] === 'Insumos para prueba de edición (corregido)' && $fila['observaciones'] === 'Llevar en conservadora');
prueba('Edición: campos protegidos intactos (tipo, paciente, solicitante) y sigue pendiente', (int) $fila['id_tipo_traslado'] === $tipo('MEDICAMENTOS') && $fila['ci_paciente'] === $antesCi
    && (int) $fila['id_usuario_solicita'] === idUsuario('10000002') && $fila['est'] === 'PENDIENTE');
prueba('Edición: no duplica solicitudes ni genera traslados', (int) uno('SELECT COUNT(*) FROM solicitud_traslado') === $antesSol && (int) uno('SELECT COUNT(*) FROM traslado') === $antesTr);
$aud = $pdo->query("SELECT * FROM auditoria WHERE accion = 'solicitud.modificar' AND id_entidad = '$sx' ORDER BY id_auditoria DESC LIMIT 1")->fetch();
$antesA = json_decode((string) ($aud['antes'] ?? '{}'), true);
$despuesA = json_decode((string) ($aud['despues'] ?? '{}'), true);
prueba('Edición: auditoría con usuario, valores anteriores y nuevos y motivo', $aud && (int) $aud['id_usuario'] === idUsuario('10000003') && ($antesA['prioridad'] ?? '') === 'Normal'
    && ($despuesA['prioridad'] ?? '') === 'Alta' && isset($antesA['fecha_hora'], $despuesA['fecha_hora']) && $aud['motivo'] === $mod['motivo'], json_encode([$antesA, $despuesA], JSON_UNESCAPED_UNICODE));
prueba('Edición: queda en el registro de actividad', (int) uno("SELECT COUNT(*) FROM historial_estado WHERE id_solicitud = $sx AND observacion LIKE 'Datos modificados%'") === 1);
[, $j] = api('10000003', $SOL, $mod);
prueba('Edición: guardar sin cambios se informa y no registra nada', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'No hay cambios'));
[, $j] = api('10000003', $SOL, ['origen_modo' => 'direccion', 'origen_calle' => 'Calle Tres', 'origen_numero' => '1234', 'origen_localidad' => 'Montevideo'] + $mod);
prueba('Edición: cambiar el origen a una dirección particular', ($j['exito'] ?? false) === true && (int) uno("SELECT es_institucional FROM ubicacion u JOIN solicitud_traslado s ON s.id_origen = u.id_ubicacion WHERE s.id_solicitud = $sx") === 0);
[, $html] = http('10000003', 'GET', "/Modulo%20Ambulancias/Vista/seguimiento.php?id=$sx");
prueba('Detalle: el gestor ve «Modificar datos» y el registro «datos modificados»', str_contains($html, 'formEditarSolicitud') && str_contains($html, 'Solicitud: datos modificados'));
[, $html] = http('10000002', 'GET', "/Modulo%20Ambulancias/Vista/seguimiento.php?id=$sx");
prueba('Detalle: el solicitante NO ve el formulario de modificación', !str_contains($html, 'formEditarSolicitud'));
$propia = $nueva('10000003');
[, $j] = api('10000003', $SOL, ['id_solicitud' => $propia] + $mod);
prueba('Edición: nadie modifica una solicitud propia', $propia > 0 && ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'creada por usted'));
[, $html] = http('10000003', 'GET', "/Modulo%20Ambulancias/Vista/seguimiento.php?id=$propia");
prueba('Detalle: sin formulario de modificación en una solicitud propia', !str_contains($html, 'formEditarSolicitud'));
$pdo->prepare('UPDATE solicitud_traslado SET fecha_hora_solicitada = DATE_SUB(NOW(), INTERVAL 2 DAY) WHERE id_solicitud = :s')->execute([':s' => $sx]);
[, $j] = api('10000003', $SOL, ['accion' => 'aprobar', 'id_solicitud' => $sx]);
prueba('Aprobación: una solicitud con fecha vencida no se aprueba (datos inválidos)', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'ya pasó'));
[, $j] = api('10000003', $SOL, ['fecha_hora' => (new DateTimeImmutable('+3 days'))->setTime(9, 0)->format('Y-m-d\TH:i'), 'origen_modo' => 'actual'] + $mod);
[, $j2] = api('10000003', $SOL, ['accion' => 'aprobar', 'id_solicitud' => $sx]);
prueba('Aprobación: corregida la fecha, se aprueba y genera un solo traslado', ($j['exito'] ?? false) && ($j2['exito'] ?? false) && (int) uno("SELECT COUNT(*) FROM traslado WHERE id_solicitud = $sx") === 1);
[, $j] = api('10000003', $SOL, ['fecha_hora' => (new DateTimeImmutable('+4 days'))->setTime(9, 0)->format('Y-m-d\TH:i')] + $mod);
prueba('Edición: una solicitud ya aprobada no se modifica', ($j['exito'] ?? true) === false && str_contains((string) ($j['mensaje'] ?? ''), 'ya fue resuelta'));
[$c] = api('10000003', $SOL, $mod, 'token-falso');
prueba('Edición: sin token CSRF válido se rechaza (403)', $c === 403);

// ======================================================================
seccion('15. Versión 2.0.7: código QR propio por documento');
// ======================================================================
$PAG = '/Modulo%20Documentacion/Vista/documento.php';
$carpetaUp = __DIR__ . '/../Modulo Documentacion/uploads/documentos';
$contarPdf = static fn(): int => count(glob($carpetaUp . '/doc_*.pdf') ?: []);
$pdfA = tempnam(sys_get_temp_dir(), 'pdf'); file_put_contents($pdfA, "%PDF-1.4\n% documento A 2.0.7\n%%EOF");
$pdfB = tempnam(sys_get_temp_dir(), 'pdf'); file_put_contents($pdfB, "%PDF-1.4\n% documento B 2.0.7, otro contenido\n%%EOF");
$antes = $contarPdf();
prueba('Las pruebas ven la carpeta de PDF de la aplicación (necesario para verificar archivos)', $antes > 0, 'montar el volumen de uploads en el contenedor de pruebas');
[, $jA] = api('10000010', $DOC, ['accion' => 'crear', 'titulo' => 'Preparación QR A', 'id_categoria' => 1, 'archivo' => new CURLFile($pdfA, 'application/pdf', 'a.pdf')]);
[, $jB] = api('10000010', $DOC, ['accion' => 'crear', 'titulo' => 'Preparación QR B', 'id_categoria' => 1, 'archivo' => new CURLFile($pdfB, 'application/pdf', 'b.pdf')]);
$idA = (int) ($jA['id_documento'] ?? 0); $idB = (int) ($jB['id_documento'] ?? 0);
$tA = (string) uno('SELECT token_qr FROM documento WHERE id_documento = :d', [':d' => $idA]);
$tB = (string) uno('SELECT token_qr FROM documento WHERE id_documento = :d', [':d' => $idB]);
prueba('Carga: el PDF se guarda y el QR se genera automáticamente', ($jA['exito'] ?? false) && $idA > 0 && preg_match('/^[A-Za-z0-9_-]{43}$/', $tA) === 1 && $contarPdf() === $antes + 2);
prueba('Cada documento recibe un QR distinto', $tB !== '' && $tA !== $tB);
prueba('El token es único en la base (índice UNIQUE)', (int) uno("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'documento' AND index_name = 'uq_documento_token_qr' AND non_unique = 0") === 1
    && (int) uno('SELECT COUNT(*) - COUNT(DISTINCT token_qr) FROM documento WHERE token_qr IS NOT NULL') === 0);
$urlEsperada = rtrim((string) getenv('SIGSM_URL_BASE'), '/') . $PAG . '?d=' . $tA;
prueba('La respuesta de la carga trae la URL del QR (dominio configurado, solo el token)', ($jA['url_qr'] ?? '') === $urlEsperada && !preg_match('/[?&]id=|uploads|doc_[a-f0-9]/', $urlEsperada));
$filaA = $pdo->query("SELECT token_qr, token_qr_creado FROM documento WHERE id_documento = $idA")->fetch();
$pdo->exec("UPDATE documento SET titulo = 'Preparación QR A' WHERE id_documento = $idA");
prueba('El token queda guardado (persistencia, con fecha de creación)', $filaA['token_qr'] === $tA && $filaA['token_qr_creado'] !== null);
[, $jE] = api('10000010', $DOC, ['accion' => 'actualizar', 'id_documento' => $idA, 'titulo' => 'Preparación QR A', 'descripcion' => 'editado', 'id_categoria' => 1]);
prueba('Editar el documento no cambia su QR (los impresos siguen sirviendo)', ($jE['exito'] ?? false) && uno("SELECT token_qr FROM documento WHERE id_documento = $idA") === $tA);
[, $html] = http('10000010', 'GET', '/Modulo%20Documentacion/Vista/panel-documentacion.php');
prueba('Panel: «Mostrar QR» en la tarjeta del documento, con su URL', str_contains($html, 'data-qr-documento') && str_contains($html, htmlspecialchars($urlEsperada, ENT_QUOTES)) && str_contains($html, 'id="modalQrDocumento"'));
[, $html] = http('10000010', 'GET', '/Modulo%20Documentacion/Vista/cargar-documento.php');
prueba('Carga de archivos: «Mostrar QR» en la fila del documento', str_contains($html, 'Mostrar QR del documento') && str_contains($html, htmlspecialchars($urlEsperada, ENT_QUOTES)));
[$c, $html] = http('anon', 'GET', "$PAG?d=$tA");
prueba('Página pública del documento: sin sesión, muestra solo ese documento', $c === 200 && str_contains($html, 'Preparación QR A') && !str_contains($html, 'Preparación QR B') && str_contains($html, "servir-documento.php?d=$tA&amp;accion=descargar"));
[$c, $cuerpo, $cab] = http('anon', 'GET', "$SERV?d=$tA&accion=ver");
prueba('Ver el PDF por el QR (inline)', $c === 200 && $cuerpo === file_get_contents($pdfA) && stripos($cab, 'Content-Disposition: inline') !== false);
[$c, $cuerpo, $cab] = http('anon', 'GET', "$SERV?d=$tA&accion=descargar");
prueba('Descargar el PDF por el QR (attachment)', $c === 200 && $cuerpo === file_get_contents($pdfA) && stripos($cab, 'Content-Disposition: attachment') !== false);
prueba('Los accesos por QR quedan auditados, sin IP ni navegador del paciente', (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion IN ('documento.qr.ver','documento.qr.descargar') AND id_entidad = :d AND ip IS NULL AND user_agent IS NULL AND id_usuario IS NULL", [':d' => $idA]) >= 2);
$inv0 = (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'documento.qr.token_invalido'");
$rechazados = 0;
foreach (['', 'abc', str_repeat('A', 43), substr($tA, 0, 42) . ($tA[42] === 'A' ? 'B' : 'A'), $tA . 'x', '../../uploads/documentos/x', "' OR 1=1 -- "] as $malo) {
    [$c1, $b1] = http('anon', 'GET', "$SERV?d=" . rawurlencode($malo));
    [$c2] = http('anon', 'GET', "$PAG?d=" . rawurlencode($malo));
    $rechazados += (int) ($c1 === 404 && !str_starts_with($b1, '%PDF') && $c2 === 404);
}
prueba('Tokens inválidos, alterados o con rutas se rechazan (404) y se auditan', $rechazados === 7 && (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'documento.qr.token_invalido'") >= $inv0 + 14);
[$c, $cuerpo, $cab] = http('anon', 'GET', "$SERV?d=$tA&id=$idB&accion=ver");
prueba('Cambiar «id» en la URL no da acceso a otro documento (se entrega solo el del token)', $c === 200 && $cuerpo === file_get_contents($pdfA));
[$c] = http('anon', 'GET', "$SERV?id=$idB");
prueba('Sin token ni sesión, un id secuencial no da acceso (403)', $c === 403);
[$c] = http('anon', 'GET', "$SERV?d[]=$tA");
prueba('Parámetro con formato inesperado se rechaza', $c === 404);
api('10000010', $DOC, ['accion' => 'suspender', 'id_documento' => $idB]);
[$c] = http('anon', 'GET', "$SERV?d=$tB");
[$c2] = http('anon', 'GET', "$PAG?d=$tB");
prueba('Documento suspendido: su QR deja de entregar el PDF (404)', $c === 404 && $c2 === 404);
api('10000010', $DOC, ['accion' => 'reactivar', 'id_documento' => $idB]);
[$c] = http('anon', 'GET', "$SERV?d=$tB");
prueba('Reactivado: el mismo QR vuelve a funcionar', $c === 200);
$tC = (string) uno('SELECT token_qr FROM documento WHERE id_documento = :d', [':d' => $docConf]);
[$c] = http('anon', 'GET', "$SERV?d=$tC");
[$c2, $html2] = http('anon', 'GET', "$PAG?d=$tC");
prueba('Confidencial: tiene token (migración) pero el QR no da acceso (404)', preg_match('/^[A-Za-z0-9_-]{43}$/', $tC) === 1 && $c === 404 && $c2 === 404
    && !str_contains($html2, (string) uno('SELECT titulo FROM documento WHERE id_documento = :d', [':d' => $docConf])));
[, $html] = http('10000014', 'GET', '/Modulo%20Documentacion/Vista/panel-documentacion.php');
[, $html3] = http('10000014', 'GET', '/Modulo%20Documentacion/Vista/cargar-documento.php');
prueba('Confidencial: ninguna pantalla muestra su QR', !str_contains($html . $html3, $tC));
[$c] = http('anon', 'GET', '/Modulo%20Documentacion/Vista/parcial-qr-documento.php');
prueba('El parcial del modal no expone datos ni errores al abrirse directo (404)', $c === 404);
// Reversión: se fuerza una falla al registrar (después de guardar el PDF) con una restricción CHECK temporal
$migra = new PDO('mysql:host=' . getenv('SIGSM_DB_HOST') . ';dbname=' . getenv('SIGSM_DB_NAME') . ';charset=utf8mb4', getenv('SIGSM_MIGRA_USER'), getenv('SIGSM_MIGRA_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$disparador = false;
try {
    $migra->exec("ALTER TABLE documento ADD CONSTRAINT chk_prueba_falla_qr CHECK (titulo <> 'Falla forzada QR')");
    $disparador = true;
} catch (Throwable $e) {
    echo "  (no se pudo crear la restricción de prueba: {$e->getMessage()})\n";
}
$antes = $contarPdf(); $filas = (int) uno('SELECT COUNT(*) FROM documento');
[$c, $jF] = api('10000010', $DOC, ['accion' => 'crear', 'titulo' => 'Falla forzada QR', 'id_categoria' => 1, 'archivo' => new CURLFile($pdfA, 'application/pdf', 'f.pdf')]);
if ($disparador) { $migra->exec('ALTER TABLE documento DROP CHECK chk_prueba_falla_qr'); }
prueba('Si falla el registro: se revierte, no queda QR ni fila ni archivo huérfano', $disparador && $antes > 0 && ($jF['exito'] ?? true) === false && $contarPdf() === $antes
    && (int) uno('SELECT COUNT(*) FROM documento') === $filas && (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'documento.crear' AND despues LIKE '%Falla forzada QR%'") === 0);
$antes = $contarPdf();
[, $jN] = api('10000010', $DOC, ['accion' => 'crear', 'titulo' => 'Sin PDF', 'id_categoria' => 1]);
prueba('Sin PDF guardado no hay documento ni QR', ($jN['exito'] ?? true) === false && (int) uno("SELECT COUNT(*) FROM documento WHERE titulo = 'Sin PDF'") === 0 && $contarPdf() === $antes);

// ======================================================================
seccion('16. Versión 2.0.8: asistente de instalación, fuentes locales e institución configurable');
// ======================================================================
$INST = '/Servicios%20Comunes/Instalacion';
[$c, , $cab] = http('anon', 'GET', "$INST/asistente.php");
prueba('Instalación existente: el asistente no está disponible (redirige al login)', $c === 302 && str_contains($cab, 'Location: /index.php'));
[$c, $cuerpo] = http('anon', 'POST', "$INST/procesar-instalacion.php", ['accion' => 'finalizar']);
$j = json_decode($cuerpo, true) ?: [];
prueba('Instalación existente: el endpoint del asistente responde 409 y no crea nada', $c === 409 && ($j['exito'] ?? true) === false);
prueba('El intento queda auditado', (int) uno("SELECT COUNT(*) FROM auditoria WHERE accion = 'instalacion.acceso_denegado'") >= 1);
[$c] = http('anon', 'GET', '/database/instalacion.php');
prueba('La herramienta de consola no se sirve por HTTP', $c === 403 || $c === 404);
[$c, $html] = http('anon', 'GET', '/index.php');
prueba('Login sin recursos externos (fuentes locales, sin Google)', $c === 200 && !str_contains($html, 'googleapis') && !str_contains($html, 'googleusercontent') && str_contains($html, '/assets/fuentes/fuentes.css'));
[$c, $css] = http('anon', 'GET', '/assets/fuentes/fuentes.css');
[$c2, $woff] = http('anon', 'GET', '/assets/fuentes/MaterialSymbolsOutlined.woff2');
prueba('Las fuentes se sirven desde el propio servidor', $c === 200 && str_contains($css, 'Material Symbols Outlined') && $c2 === 200 && str_starts_with($woff, 'wOF2'));
$pdo->exec("INSERT INTO configuracion (clave, valor, tipo) VALUES ('institucion.nombre', 'Institución Ejemplo', 'texto') ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
[, $html] = http('anon', 'GET', '/index.php');
[, $html2] = http('anon', 'GET', '/Modulo%20Documentacion/Vista/repositorio-publico.php?t=' . rawurlencode((string) getenv('SIGSM_TOKEN')));
prueba('El nombre de la institución configurado se muestra en el login y en el repositorio público', str_contains($html, 'Institución Ejemplo') && str_contains($html2, 'Institución Ejemplo'));
$pdo->exec("UPDATE configuracion SET valor = '' WHERE clave = 'institucion.nombre'"); // vacío = nombre por defecto

seccion('17. Auditoría integral: fragmentos de vista abiertos directo por URL');
foreach (['/Modulo%20Ambulancias/Vista/parcial-edicion-solicitud.php', '/Servicios%20Comunes/Vista%20General/navbar.php',
          '/Servicios%20Comunes/Vista%20General/encabezado.php', '/Servicios%20Comunes/Vista%20General/pie.php',
          '/Servicios%20Comunes/Vista%20General/sin-permiso.php'] as $parcial) {
    [$c, $html] = http('anon', 'GET', $parcial);
    prueba("Fragmento $parcial abierto directo: 404 sin contenido ni error", $c === 404 && trim($html) === '');
}
$idPend = $nueva('10000002');
[$c, $html] = http('10000003', 'GET', "/Modulo%20Ambulancias/Vista/seguimiento.php?id=$idPend");
prueba('Incluido desde «Ver detalle», el formulario de modificación sigue mostrándose', $c === 200 && str_contains($html, 'data-ubicacion-edicion'));
[$c, $html] = http('10000002', 'GET', '/Modulo%20Administracion/Vista/auditoria.php');
prueba('Incluida por protegerVista, la página 403 sigue completa (encabezado, aviso y pie)', $c === 403 && str_contains($html, 'Acceso no autorizado') && str_contains($html, 'sigsm.js') && str_contains($html, '</html>'));

echo "\n\033[1mResultado: {$resultados['ok']} pruebas correctas, {$resultados['fallo']} con fallo.\033[0m\n";
foreach ($fallos as $f) {
    echo "  - $f\n";
}
exit($resultados['fallo'] === 0 ? 0 : 1);
