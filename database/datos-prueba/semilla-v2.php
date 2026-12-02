<?php
/*
 * SEMILLA DE DATOS FICTICIOS — SOLO ENTORNO DE PRUEBA V2.
 * Se niega a ejecutarse si SIGSM_ENTORNO no es "prueba".
 * Ningún dato corresponde a personas reales (nombres con sufijo "(Prueba)", cédulas 1000000x / 9000000x).
 *
 * Uso: docker compose -f entorno-v2/docker-compose.yml exec app php database/datos-prueba/semilla-v2.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !in_array(getenv('SIGSM_ENTORNO'), ['prueba', 'demo'], true)) {
    fwrite(STDERR, "La semilla solo se ejecuta por consola con SIGSM_ENTORNO=prueba o demo.\n");
    exit(1);
}

$raiz = dirname(__DIR__, 2);
require_once $raiz . '/Servicios Comunes/Conexion BD/conexion.php';
require_once $raiz . '/Modulo Ambulancias/Modelo/TrasladoModelo.php';
require_once $raiz . '/Modulo Ambulancias/Modelo/SolicitudModelo.php';
require_once $raiz . '/Modulo Flota/Modelo/FlotaModelo.php';

date_default_timezone_set('America/Montevideo');
mt_srand(20261202);
$pdo = Conexion::obtenerConexion();
$_SESSION = [];

// Entorno "demo": usuarios y contraseñas desde un archivo FUERA del repositorio (SIGSM_SEMILLA_USUARIOS)
$demo = getenv('SIGSM_ENTORNO') === 'demo';
$S = $demo ? 'demo' : 'prueba';
// En la instancia compartida los nombres se muestran sin sufijos técnicos; el carácter ficticio
// queda indicado en descripciones, observaciones y en el contenido de cada PDF.
$suf = $demo ? '' : " ($S)";
$dato = $demo ? 'dato ficticio' : "dato de $S";
$def = require (getenv('SIGSM_SEMILLA_USUARIOS') ?: __DIR__ . '/usuarios-prueba.php');
$primera = $def['usuarios'][0]['cedula'];
$c0 = $pdo->prepare('SELECT COUNT(*) FROM usuario WHERE cedula = :c');
$c0->execute([':c' => $primera]);
if ((int) $c0->fetchColumn() > 0) {
    echo "La semilla ya fue aplicada (existe el usuario $primera).\n";
    exit(0);
}
$porClave = [];
$ok = static fn (string $t) => print("  ✓ $t\n");

// ---------------------------------------------------------------- Áreas
$areas = [];
foreach (["Dirección{$suf}", "Enfermería Piso 8{$suf}", "Unidad de Enlace{$suf}", "Servicio de Transporte{$suf}", "Laboratorio{$suf}"] as $nombre) {
    $pdo->prepare('INSERT INTO area (nombre, descripcion) VALUES (:n, :d)')->execute([':n' => $nombre, ':d' => 'Área ficticia de ejemplo']);
    $areas[$nombre] = (int) $pdo->lastInsertId();
}
$ok('Áreas ficticias: ' . count($areas));

// ---------------------------------------------------------------- Usuarios y roles
$roles = [];
foreach ($pdo->query('SELECT id_rol, codigo FROM rol') as $r) {
    $roles[$r['codigo']] = (int) $r['id_rol'];
}
$idAdminV1 = (int) $pdo->query("SELECT id_usuario FROM usuario WHERE cedula = '12345678'")->fetchColumn();
$ids = [];
foreach ($def['usuarios'] as $u) {
    $hash = password_hash($u['contrasena'] ?? $def['contrasena'], PASSWORD_DEFAULT);
    $pdo->prepare(
        'INSERT INTO usuario (cedula, contrasena, nombre, apellido, email, activo, id_area, fecha_alta, motivo_estado)
         VALUES (:c, :h, :n, :a, :e, :act, :area, NOW(), :m)'
    )->execute([
        ':c' => $u['cedula'], ':h' => $hash, ':n' => $u['nombre'], ':a' => $u['apellido'],
        ':e' => 'usuario' . $u['cedula'] . '@' . ($demo ? 'ejemplo' : $S) . '.invalid', ':act' => ($u['activo'] ?? true) ? 1 : 0,
        ':area' => $areas[$u['area']], ':m' => ($u['activo'] ?? true) ? null : "Suspendido ($dato)",
    ]);
    $id = (int) $pdo->lastInsertId();
    $ids[$u['cedula']] = $id;
    $ids[$u['clave']] = $id;
    $porClave[$u['clave']] = $u;
    $asignar = $u['asignar'] === 'TODOS' ? array_map(static fn ($c) => [$c, null], array_keys($roles)) : $u['asignar'];
    foreach ($asignar as [$codigo, $area]) {
        $pdo->prepare('INSERT INTO usuario_rol (id_usuario, id_rol, id_area, otorgado_por, motivo) VALUES (:u, :r, :a, :o, :m)')
            ->execute([':u' => $id, ':r' => $roles[$codigo], ':a' => $area === null ? null : $areas[$area], ':o' => (isset($ids['admin']) && $ids['admin'] !== $id) ? $ids['admin'] : $idAdminV1, ':m' => $demo ? 'Asignación inicial' : "Semilla de $S"]);
    }
}
// Rol adicional de la solicitante: "Analista de encuestas".
// - Entorno de prueba: delegación de 7 días (las pruebas automáticas verifican el vencimiento).
// - Instancia compartida (demo): SIN vencimiento. Las cuentas de prueba siguen activas hasta que el
//   Hospital decida desactivarlas (decisión del responsable del proyecto, 2026-12-02).
$pdo->prepare('INSERT INTO usuario_rol (id_usuario, id_rol, vigente_hasta, otorgado_por, motivo) VALUES (:u, :r, ' . ($demo ? 'NULL' : 'DATE_ADD(NOW(), INTERVAL 7 DAY)') . ', :o, :m)')
    ->execute([':u' => $ids['solicitante'], ':r' => $roles['ANALISTA_ENCUESTAS'], ':o' => $ids['admin'], ':m' => $demo ? 'Rol adicional sin vencimiento (cuentas de prueba activas hasta que el Hospital decida)' : 'Delegación temporal de prueba (vence en 7 días)']);
$ok('Usuarios: ' . count($def['usuarios']) . ($demo ? ' (contraseñas individuales del archivo de credenciales)' : ' (contraseña común: ' . $def['contrasena'] . ')'));
if ($demo) {
    // La cuenta de la línea base V1 (12345678, contraseña pública de desarrollo) NO puede quedar usable en la demo
    $pdo->prepare("UPDATE usuario SET activo = 0, contrasena = :h, motivo_estado = 'Cuenta de la línea base V1: deshabilitada en esta instancia' WHERE cedula = '12345678'")
        ->execute([':h' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
    $ok('Cuenta heredada 12345678 deshabilitada y con contraseña aleatoria');
}

// ---------------------------------------------------------------- Ubicaciones institucionales
$pdo->exec("UPDATE ubicacion SET calle = 'Av. Italia', numero_puerta = 'S/N', localidad = 'Montevideo' WHERE nombre = 'Hospital de Clínicas - Emergencia'");
$pdo->exec("UPDATE ubicacion SET calle = '25 de Mayo', numero_puerta = '174', localidad = 'Montevideo' WHERE nombre = 'Hospital Maciel'");
$pdo->exec("UPDATE ubicacion SET es_institucional = 0, activo = 0 WHERE nombre = 'Domicilio Paciente (Centro)'");
foreach ([
    ['Hospital de Clínicas - Piso 8', 'Av. Italia', 'S/N', 'Las Heras', 'Montevideo'],
    ['Hospital de Clínicas - Laboratorio Central', 'Av. Italia', 'S/N', null, 'Montevideo'],
    ['Hospital Pasteur', 'Larravide', '74', null, 'Montevideo'],
    ["Depósito de Archivo Central{$suf}", 'Calle Ficticia', '1234', 'Calle Inventada', 'Montevideo'],
] as [$n, $c, $nu, $e, $l]) {
    $pdo->prepare('INSERT INTO ubicacion (nombre, es_institucional, calle, numero_puerta, esquina, localidad, activo) VALUES (:n, 1, :c, :nu, :e, :l, 1)')
        ->execute([':n' => $n, ':c' => $c, ':nu' => $nu, ':e' => $e, ':l' => $l]);
}
$ubic = [];
foreach ($pdo->query('SELECT id_ubicacion, nombre FROM ubicacion') as $f) {
    $ubic[$f['nombre']] = (int) $f['id_ubicacion'];
}
$ok('Ubicaciones institucionales con dirección');

// ---------------------------------------------------------------- Flota (5 unidades)
$estadosOp = [];
foreach ($pdo->query('SELECT id_estado_operativo, codigo FROM vehiculo_estado_operativo') as $f) {
    $estadosOp[$f['codigo']] = (int) $f['id_estado_operativo'];
}
$tiposV = [];
foreach ($pdo->query('SELECT id_tipo_vehiculo, nombre FROM tipo_vehiculo') as $f) {
    $tiposV[$f['nombre']] = (int) $f['id_tipo_vehiculo'];
}
$pdo->exec("UPDATE vehiculo SET identificador_interno = 'Móvil 1' WHERE matricula = 'SAM-1234'");
$pdo->exec("UPDATE vehiculo SET identificador_interno = 'Móvil 2' WHERE matricula = 'SAM-5678'");
$_SESSION['id_usuario'] = $ids['flota'];
$flota = new FlotaModelo();
$m3 = $flota->crear(['matricula' => 'SAM-2468', 'identificador_interno' => 'Móvil 3', 'id_tipo_vehiculo' => $tiposV['Ambulancia Común'], 'observaciones' => "Unidad ficticia{$suf}"], $ids['flota']);
$m4 = $flota->crear(['matricula' => 'SAM-1357', 'identificador_interno' => 'Móvil 4', 'id_tipo_vehiculo' => $tiposV['Minibús'], 'observaciones' => "Unidad ficticia{$suf}"], $ids['flota']);
$m5 = $flota->crear(['matricula' => 'SAM-9999', 'identificador_interno' => 'Móvil 5', 'id_tipo_vehiculo' => $tiposV['Ambulancia Especializada'], 'observaciones' => "Unidad ficticia{$suf}"], $ids['flota']);
$flota->cambiarEstado($m5, $estadosOp['MANTENIMIENTO'], null, 'Service programado (' . $dato . ')', $ids['flota']);
$flota->cambiarEstado($m4, $estadosOp['DISPONIBLE'], 'pendiente', 'Requiere limpieza tras último uso (' . $dato . ')', $ids['flota']);
$manana = new DateTimeImmutable('tomorrow');
$flota->registrarIndisponibilidad($m3, $manana->setTime(16, 0), $manana->setTime(23, 59), 'fuera_de_horario', 'Disponible solo hasta las 16:00 (' . $dato . ')', $ids['flota']);
$ok('Flota: 5 unidades (1 en mantenimiento, 1 con limpieza pendiente, 1 disponible hasta las 16:00 de mañana)');

// ---------------------------------------------------------------- Documentos (PDF generados, ficticios)
function pdfFicticio(string $titulo, bool $neutro = false): string
{
    // Instancia compartida (2.0.5): sin «de ejemplo», pero el PDF sigue diciendo que no tiene validez
    $texto = 'S.I.G.S.M. - ' . ($neutro ? 'SIN VALIDEZ INSTITUCIONAL: ' : 'DOCUMENTO DE EJEMPLO: ') . preg_replace('/[^A-Za-z0-9 .,:-]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $titulo));
    $contenido = "BT /F1 16 Tf 60 760 Td ($texto) Tj ET\nBT /F1 11 Tf 60 730 Td (" . ($neutro ? 'Documento del entorno de validacion de S.I.G.S.M. No usar con pacientes.' : 'Contenido ficticio de ejemplo, sin validez institucional.') . ") Tj ET";
    $objs = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length ' . strlen($contenido) . " >>\nstream\n$contenido\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objs as $i => $o) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n$o\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $o) {
        $pdf .= sprintf("%010d 00000 n \n", $o);
    }
    return $pdf . "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}
$carpeta = $raiz . '/Modulo Documentacion/uploads/documentos/';
$cats = [];
foreach ($pdo->query('SELECT id_categoria, nombre_categoria FROM categoria') as $f) {
    $cats[$f['nombre_categoria']] = (int) $f['id_categoria'];
}
$docs = [];
foreach ([
    ['Instructivo de preparación para estudios' . $suf, 'Imagenología', 0],
    ['Cuidados al alta en cardiología' . $suf, 'Cardiología', 0],
    ['Guía de acompañantes en emergencia' . $suf, 'Emergencia', 0],
    ['Pautas de alimentación en nefrología' . $suf, 'Nefrología', 0],
    ['Protocolo interno de traslado de historias clínicas', 'Dpto. Clínico de medicina', 1],
] as [$titulo, $cat, $conf]) {
    $archivo = 'doc_' . bin2hex(random_bytes(8)) . '.pdf';
    file_put_contents($carpeta . $archivo, pdfFicticio($titulo, $demo));
    $pdo->prepare('INSERT INTO documento (titulo, descripcion, archivo_url, fecha_carga, id_categoria, id_usuario_carga, activo, confidencial, token_qr, token_qr_creado)
                   VALUES (:t, :d, :a, DATE_SUB(CURDATE(), INTERVAL 400 DAY), :c, :u, 1, :conf, :qr, NOW())')
        ->execute([':t' => $titulo, ':d' => 'Documento de ejemplo con contenido ficticio.', ':a' => 'uploads/documentos/' . $archivo, ':c' => $cats[$cat] ?? array_values($cats)[0], ':u' => $ids['docs'], ':conf' => $conf,
                   ':qr' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=')]);
    $docs[] = ['id' => (int) $pdo->lastInsertId(), 'cat' => $cats[$cat] ?? array_values($cats)[0], 'conf' => $conf];
}
$ok('Documentos: ' . count($docs) . ' PDF ficticios (1 confidencial)');

// ---------------------------------------------------------------- Encuestas anónimas (últimos 13 meses)
$comentarios = ['La información fue clara.', 'Me costó encontrar el documento.', 'Muy útil para preparar el estudio.', 'Podría tener letra más grande.', 'Excelente, gracias.', 'No entendí algunos términos.'];
$utilidades = ['muy_util', 'si', 'regular', 'no', 'para_nada'];
$n = 0;
$inicio = (new DateTimeImmutable('first day of this month'))->modify('-12 months');
$publicos = array_values(array_filter($docs, static fn ($d) => !$d['conf']));
for ($dia = $inicio; $dia <= new DateTimeImmutable('today'); $dia = $dia->modify('+1 day')) {
    $cantidad = mt_rand(0, 3) + ((int) $dia->format('n') % 4 === 0 ? 1 : 0);
    for ($k = 0; $k < $cantidad; $k++) {
        $doc = $publicos[mt_rand(0, count($publicos) - 1)];
        $tendencia = (int) $dia->format('n') >= 6 ? 1 : 0;
        $cal = max(1, min(5, mt_rand(2, 5) + ($tendencia && mt_rand(0, 2) === 0 ? 1 : 0)));
        $util = $utilidades[max(0, min(4, 5 - $cal + mt_rand(-1, 0)))];
        $coment = mt_rand(0, 6) === 0 ? $comentarios[mt_rand(0, count($comentarios) - 1)] : null;
        $pdo->prepare('INSERT INTO encuesta_documento (id_documento, calificacion_acceso, utilidad, comentario, fecha_hora, id_categoria) VALUES (:d, :c, :u, :co, :f, :cat)')
            ->execute([':d' => $doc['id'], ':c' => $cal, ':u' => $util, ':co' => $coment, ':f' => $dia->setTime(mt_rand(8, 20), mt_rand(0, 59))->format('Y-m-d H:i:s'), ':cat' => $doc['cat']]);
        $n++;
    }
}
$ok("Respuestas de encuesta anónimas: $n");

// ---------------------------------------------------------------- Solicitudes y traslados (mediante los modelos)
$sol = new SolicitudModelo();
$tr = new TrasladoModelo();
$tipos = [];
foreach ($pdo->query('SELECT id_tipo_traslado, codigo FROM tipo_traslado') as $f) {
    $tipos[$f['codigo']] = (int) $f['id_tipo_traslado'];
}
$prio = [];
foreach ($pdo->query('SELECT id_prioridad, codigo FROM prioridad') as $f) {
    $prio[$f['codigo']] = (int) $f['id_prioridad'];
}
$inst = static fn (string $n) => ['modo' => 'institucional', 'id' => $ubic[$n]];
$crear = function (string $clave, array $d) use ($sol, $ids, $areas, $porClave) {
    $_SESSION['id_usuario'] = $ids[$clave];
    $area = $areas[$porClave[$clave]['area']];
    return $sol->crear($d + ['id_tipo_elemento' => 0, 'detalle_carga' => '', 'observaciones' => '', 'con_retorno' => false, 'contiene_confidencial' => false], $ids[$clave], $area)['id_solicitud'];
};
$fecha = static fn (string $mod, int $h, int $m = 0) => (new DateTimeImmutable($mod))->setTime($h, $m);
$elementos = [];
foreach ($pdo->query('SELECT id_tipo_elemento, nombre FROM tipo_elemento') as $f) {
    $elementos[$f['nombre']] = (int) $f['id_tipo_elemento'];
}

// Pendientes
$s1 = $crear('solicitante', ['id_tipo_traslado' => $tipos['PACIENTE'], 'ci_paciente' => '90000011', 'nombre_paciente' => 'Paciente', 'apellido_paciente' => 'Ficticio Once',
    'id_tipo_elemento' => $elementos['Camilla'], 'id_prioridad' => $prio['PREFERENTE'], 'fecha_hora' => $fecha('+2 days', 10, 30), 'con_retorno' => true,
    'origen' => $inst('Hospital de Clínicas - Piso 8'), 'destino' => $inst('Hospital Pasteur'), 'observaciones' => 'Consulta programada en policlínica (' . $dato . ').']);
$navidad = new DateTimeImmutable(date('Y') . '-12-25 09:00');
if ($navidad < new DateTimeImmutable()) {
    $navidad = $navidad->modify('+1 year');
}
$s2 = $crear('solicitante', ['id_tipo_traslado' => $tipos['PACIENTE'], 'ci_paciente' => '90000012', 'nombre_paciente' => 'Paciente', 'apellido_paciente' => 'Ficticio Doce',
    'id_tipo_elemento' => $elementos['Silla de Ruedas'], 'id_prioridad' => $prio['NORMAL'], 'fecha_hora' => $navidad,
    'origen' => $inst('Hospital de Clínicas - Emergencia'),
    'destino' => ['modo' => 'direccion', 'calle' => 'Calle Ficticia', 'numero' => '1500', 'esquina' => 'Pasaje Inventado', 'localidad' => 'Montevideo', 'referencia' => 'Portón verde (' . $dato . ')']]);
$s3 = $crear('gestora_area', ['id_tipo_traslado' => $tipos['DOCUMENTACION'], 'detalle_carga' => '2 cajas de historias clínicas', 'id_prioridad' => $prio['NORMAL'],
    'fecha_hora' => $fecha('+1 day', 8, 0), 'origen' => $inst('Hospital de Clínicas - Emergencia'), 'destino' => $inst("Depósito de Archivo Central{$suf}"),
    'contiene_confidencial' => true, 'conf_descripcion' => 'Historias clínicas del servicio (lote ficticio 2026-A)', 'conf_bultos' => 2, 'conf_precinto' => 'PRC-0001', 'conf_destinatario' => 'Responsable de Archivo' . $suf, 'conf_cargo' => 'Archivo']);
$s4 = $crear('gestora_area', ['id_tipo_traslado' => $tipos['MATERIAL_BIOLOGICO'], 'detalle_carga' => 'Conservadora con 12 muestras (ficticio)', 'id_prioridad' => $prio['ALTA'],
    'fecha_hora' => $fecha('+1 day', 11, 0), 'origen' => $inst('Hospital Maciel'), 'destino' => $inst('Hospital de Clínicas - Laboratorio Central')]);
$ok('Solicitudes pendientes: 4 (una en Navidad, una con documentación confidencial, una de material biológico)');

// Aprobadas: por asignar, asignada, en curso, finalizada; rechazada y cancelada
$s5 = $crear('solicitante', ['id_tipo_traslado' => $tipos['MEDICAMENTOS'], 'detalle_carga' => 'Insumos de farmacia (ficticio)', 'id_prioridad' => $prio['NORMAL'],
    'fecha_hora' => $fecha('+1 day', 9, 0), 'origen' => $inst('Hospital Pasteur'), 'destino' => $inst('Hospital de Clínicas - Piso 8')]);
$_SESSION['id_usuario'] = $ids['gestor'];
$t5 = $sol->aprobar($s5, $ids['gestor'], 'Aprobado (' . $dato . ')');

$s6 = $crear('solicitante', ['id_tipo_traslado' => $tipos['PACIENTE'], 'ci_paciente' => '90000013', 'nombre_paciente' => 'Paciente', 'apellido_paciente' => 'Ficticio Trece',
    'id_tipo_elemento' => $elementos['Camilla'], 'id_prioridad' => $prio['NORMAL'], 'fecha_hora' => $fecha('+1 day', 10, 0),
    'origen' => $inst('Hospital de Clínicas - Emergencia'), 'destino' => $inst('Hospital Maciel')]);
$_SESSION['id_usuario'] = $ids['gestor'];
$t6 = $sol->aprobar($s6, $ids['gestor'], null);
$tr->asignar($t6, (int) $pdo->query("SELECT id_vehiculo FROM vehiculo WHERE matricula = 'SAM-1234'")->fetchColumn(), $ids['chofer1'], $ids['acomp1'],
    $fecha('+1 day', 10, 0), $fecha('+1 day', 11, 30), $ids['gestor'], $demo ? 'Asignación inicial' : 'Asignación de prueba');

$s7 = $crear('gestora_area', ['id_tipo_traslado' => $tipos['PERSONAL'], 'detalle_carga' => '3 funcionarios a jornada de capacitación (ficticio)', 'id_prioridad' => $prio['NORMAL'],
    'fecha_hora' => new DateTimeImmutable('+10 minutes'), 'origen' => $inst('Hospital de Clínicas - Piso 8'), 'destino' => $inst('Hospital Pasteur')]);
$_SESSION['id_usuario'] = $ids['gestor'];
$t7 = $sol->aprobar($s7, $ids['gestor'], null);
$ahora = new DateTimeImmutable();
$tr->asignar($t7, $m4, $ids['chofer2'], $ids['acomp2'], $ahora->modify('-5 minutes'), $ahora->modify('+80 minutes'), $ids['gestor'], null);
$_SESSION['id_usuario'] = $ids['chofer2'];
$tr->iniciar($t7, $ids['chofer2'], true);

$s8 = $crear('solicitante', ['id_tipo_traslado' => $tipos['MATERIAL_BIOLOGICO'], 'detalle_carga' => 'Muestras de sangre (ficticio)', 'id_prioridad' => $prio['PREFERENTE'],
    'fecha_hora' => new DateTimeImmutable('+5 minutes'), 'origen' => $inst('Hospital de Clínicas - Piso 8'), 'destino' => $inst('Hospital de Clínicas - Laboratorio Central')]);
$_SESSION['id_usuario'] = $ids['gestor'];
$t8 = $sol->aprobar($s8, $ids['gestor'], null);
$tr->asignar($t8, (int) $pdo->query("SELECT id_vehiculo FROM vehiculo WHERE matricula = 'SAM-5678'")->fetchColumn(), $ids['chofer1'], $ids['acomp1'],
    $ahora->modify('-30 minutes'), $ahora->modify('-1 minute'), $ids['gestor'], null);
$_SESSION['id_usuario'] = $ids['chofer1'];
$tr->iniciar($t8, $ids['chofer1'], true);
$tr->finalizar($t8, $ids['chofer1'], true, ['recibido_por_nombre' => 'Técnica de Laboratorio' . $suf, 'recibido_por_cargo' => 'Laboratorio', 'conforme' => true]);

$s9 = $crear('solicitante', ['id_tipo_traslado' => $tipos['OTRO'], 'detalle_carga' => 'Traslado de mobiliario (ficticio)', 'id_prioridad' => $prio['NORMAL'],
    'fecha_hora' => $fecha('+3 days', 14, 0), 'origen' => $inst('Hospital de Clínicas - Piso 8'), 'destino' => $inst('Hospital Maciel')]);
$_SESSION['id_usuario'] = $ids['gestor'];
$sol->rechazar($s9, $ids['gestor'], 'No corresponde al servicio de traslados: gestionar con Servicios Generales (' . $dato . ').');

$s10 = $crear('solicitante', ['id_tipo_traslado' => $tipos['PACIENTE'], 'ci_paciente' => '90000014', 'nombre_paciente' => 'Paciente', 'apellido_paciente' => 'Ficticio Catorce',
    'id_tipo_elemento' => $elementos['Ninguno'], 'id_prioridad' => $prio['NORMAL'], 'fecha_hora' => $fecha('+4 days', 9, 0),
    'origen' => $inst('Hospital de Clínicas - Emergencia'), 'destino' => $inst('Hospital Pasteur')]);
$_SESSION['id_usuario'] = $ids['solicitante'];
$sol->cancelar($s10, $ids['solicitante'], 'El paciente recibió el alta antes (' . $dato . ').');
$ok('Circuito: 1 por asignar, 1 asignada (mañana 10:00, Móvil 1), 1 en curso, 1 finalizada con entrega, 1 rechazada, 1 cancelada');

// Historial de traslados finalizados en semanas anteriores (inserción directa: el circuito ya ocurrió)
$idEst = [];
foreach ($pdo->query('SELECT id_estado, codigo FROM estado_traslado') as $f) {
    $idEst[$f['codigo']] = (int) $f['id_estado'];
}
$idSol = [];
foreach ($pdo->query('SELECT id_estado_solicitud, codigo FROM estado_solicitud') as $f) {
    $idSol[$f['codigo']] = (int) $f['id_estado_solicitud'];
}
$canal = (int) $pdo->query("SELECT id_canal FROM canal_solicitud WHERE nombre = 'App Interna'")->fetchColumn();
$ruta = (int) $pdo->query('SELECT id_ruta FROM ruta LIMIT 1')->fetchColumn();
$vehiculosIds = $pdo->query('SELECT id_vehiculo FROM vehiculo WHERE activo = 1')->fetchAll(PDO::FETCH_COLUMN);
for ($k = 1; $k <= 24; $k++) {
    $cuando = (new DateTimeImmutable("-$k days"))->setTime(8 + ($k % 8), 0);
    $tipo = ['MEDICAMENTOS', 'MATERIAL_BIOLOGICO', 'DOCUMENTACION', 'EQUIPAMIENTO'][$k % 4];
    $pdo->prepare(
        "INSERT INTO solicitud_traslado (id_origen, id_destino, id_canal, id_usuario_solicita, fecha_creacion, id_tipo_traslado, id_area_solicitante, id_prioridad,
            fecha_hora_solicitada, detalle_carga, id_estado_solicitud, id_usuario_resuelve, fecha_resolucion)
         VALUES (:o, :d, :c, :u, :fc, :t, :a, :p, :fh, :carga, :e, :r, :fr)"
    )->execute([':o' => $ubic['Hospital Maciel'], ':d' => $ubic['Hospital de Clínicas - Emergencia'], ':c' => $canal, ':u' => $ids[$k % 2 ? 'solicitante' : 'gestora_area'],
        ':fc' => $cuando->modify('-1 day')->format('Y-m-d H:i:s'), ':t' => $tipos[$tipo], ':a' => $areas[$k % 2 ? "Enfermería Piso 8{$suf}" : "Unidad de Enlace{$suf}"],
        ':p' => $prio['NORMAL'], ':fh' => $cuando->format('Y-m-d H:i:s'), ':carga' => "Carga ficticia de historial{$suf}", ':e' => $idSol['APROBADA'], ':r' => $ids['gestor'], ':fr' => $cuando->modify('-20 hours')->format('Y-m-d H:i:s')]);
    $sid = (int) $pdo->lastInsertId();
    $veh = (int) $vehiculosIds[$k % count($vehiculosIds)];
    $pdo->prepare('INSERT INTO traslado (id_solicitud, id_vehiculo, id_chofer, id_enfermero, id_ruta, hora_prevista, hora_fin_estimada, hora_real, hora_retorno, id_estado_actual)
                   VALUES (:s, :v, :c, :e, :r, :h, :hf, :h2, :hf2, :est)')
        ->execute([':s' => $sid, ':v' => $veh, ':c' => $ids['chofer1'], ':e' => $ids['acomp1'], ':r' => $ruta, ':h' => $cuando->format('Y-m-d H:i:s'),
            ':hf' => $cuando->modify('+60 minutes')->format('Y-m-d H:i:s'), ':h2' => $cuando->format('Y-m-d H:i:s'), ':hf2' => $cuando->modify('+55 minutes')->format('Y-m-d H:i:s'), ':est' => $idEst['FINALIZADO']]);
    $tid = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO reserva_vehiculo (id_vehiculo, id_traslado, inicio, fin, estado, creado_por) VALUES (:v, :t, :i, :f, 'cumplida', :u)")
        ->execute([':v' => $veh, ':t' => $tid, ':i' => $cuando->format('Y-m-d H:i:s'), ':f' => $cuando->modify('+55 minutes')->format('Y-m-d H:i:s'), ':u' => $ids['gestor']]);
    $hist = $pdo->prepare('INSERT INTO historial_estado (id_solicitud, id_traslado, id_estado, id_estado_solicitud, estado_anterior, id_usuario, fecha_hora, observacion) VALUES (:s, :t, :e, :es, :a, :u, :f, :o)');
    $hist->execute([':s' => $sid, ':t' => null, ':e' => null, ':es' => $idSol['PENDIENTE'], ':a' => null, ':u' => $ids[$k % 2 ? 'solicitante' : 'gestora_area'], ':f' => $cuando->modify('-1 day')->format('Y-m-d H:i:s'), ':o' => 'Solicitud creada']);
    $hist->execute([':s' => $sid, ':t' => null, ':e' => null, ':es' => $idSol['APROBADA'], ':a' => 'PENDIENTE', ':u' => $ids['gestor'], ':f' => $cuando->modify('-20 hours')->format('Y-m-d H:i:s'), ':o' => 'Aprobada']);
    $hist->execute([':s' => $sid, ':t' => $tid, ':e' => $idEst['ASIGNADO'], ':es' => null, ':a' => 'POR_ASIGNAR', ':u' => $ids['gestor'], ':f' => $cuando->modify('-18 hours')->format('Y-m-d H:i:s'), ':o' => 'Asignado']);
    $hist->execute([':s' => $sid, ':t' => $tid, ':e' => $idEst['EN_CURSO'], ':es' => null, ':a' => 'ASIGNADO', ':u' => $ids['chofer1'], ':f' => $cuando->format('Y-m-d H:i:s'), ':o' => 'Traslado iniciado']);
    $hist->execute([':s' => $sid, ':t' => $tid, ':e' => $idEst['FINALIZADO'], ':es' => null, ':a' => 'EN_CURSO', ':u' => $ids['chofer1'], ':f' => $cuando->modify('+55 minutes')->format('Y-m-d H:i:s'), ':o' => 'Traslado finalizado']);
}
$ok('Historial: 24 traslados finalizados en los últimos 24 días');

// Instancia compartida: textos neutros (sin «ficticio», «de ejemplo»). Ver textos-neutros.php.
if ($demo) {
    require_once __DIR__ . '/textos-neutros.php';
    $r = neutralizarTextos($pdo);
    $ok('Textos neutros: ' . array_sum($r['cambios']) . ' valor(es) en ' . count($r['cambios']) . ' columna(s); restan: ' . ($r['resto'] ? json_encode($r['resto']) : 'ninguno'));
}

unset($_SESSION['id_usuario']);
echo "Semilla aplicada ($S).\n";
