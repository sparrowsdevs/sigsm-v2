<?php
/*
 * 2.0.8 — Endpoint del asistente de primera instalación.
 * Acciones: verificar_codigo, finalizar. Solo funciona mientras la instalación está «pendiente».
 * Exige POST + token CSRF; «finalizar» exige además la verificación del código en esta sesión
 * y vuelve a comprobar, con bloqueo de fila, que la instalación siga pendiente y sin usuarios.
 */
declare(strict_types=1);

require_once __DIR__ . '/../Autenticacion/AuthController.php';
require_once __DIR__ . '/EstadoInstalacion.php';

Http::manejarErroresJson('instalacion');
$auth = new AuthController(); // solo inicia la sesión (cookie segura); no exige usuario

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Http::json(false, 'Método no permitido.', [], 405);
}
if (!EstadoInstalacion::pendiente()) {
    Auditoria::registrarSeguro('instalacion.acceso_denegado', 'configuracion', EstadoInstalacion::ESTADO, 'Asistente usado con la instalación ya inicializada');
    Http::json(false, 'Esta instalación ya fue inicializada. Ingrese desde la pantalla de inicio de sesión.', ['redirigir' => '/index.php'], 409);
}
if (!Csrf::valido()) {
    Http::json(false, 'La sesión del asistente venció. Recargue la página.', [], 403);
}

$accion = (string) ($_POST['accion'] ?? '');

if ($accion === 'verificar_codigo') {
    [$ok, $mensaje] = EstadoInstalacion::verificarCodigo((string) ($_POST['codigo'] ?? ''));
    if (!$ok) {
        Auditoria::registrarSeguro('instalacion.codigo_fallido', 'configuracion', EstadoInstalacion::CODIGO, $mensaje);
        Http::json(false, $mensaje, [], 403);
    }
    session_regenerate_id(true);
    $_SESSION['instalacion_verificada'] = time();
    Csrf::regenerar();
    Auditoria::registrarSeguro('instalacion.codigo_verificado', 'configuracion', EstadoInstalacion::CODIGO, null, 'ok');
    Http::json(true, $mensaje);
}

if ($accion !== 'finalizar') {
    Http::json(false, 'Acción no válida.', [], 400);
}
if (!EstadoInstalacion::sesionVerificada()) {
    Http::json(false, 'Primero ingrese el código de instalación.', [], 403);
}

// ------------------------------------------------------------------ validación
$errores = [];
$texto = static fn (string $k): string => trim(preg_replace('/\s+/u', ' ', (string) ($_POST[$k] ?? '')) ?? '');
$lista = static function (string $k, int $max) use (&$errores): array {
    $salida = [];
    foreach (preg_split('/\R/u', (string) ($_POST[$k] ?? '')) ?: [] as $linea) {
        $linea = trim(preg_replace('/\s+/u', ' ', $linea) ?? '');
        if ($linea === '') {
            continue;
        }
        if (mb_strlen($linea) < 2 || mb_strlen($linea) > $max) {
            $errores[] = "«" . mb_substr($linea, 0, 40) . "»: cada elemento debe tener entre 2 y $max caracteres.";
            continue;
        }
        $salida[mb_strtolower($linea)] = $linea; // sin repetidos (sin distinguir mayúsculas)
    }
    return array_values($salida);
};

$institucion = $texto('institucion_nombre');
$nombre = $texto('nombre');
$apellido = $texto('apellido');
$cedula = preg_replace('/\D/', '', (string) ($_POST['cedula'] ?? '')) ?? '';
$email = trim((string) ($_POST['email'] ?? ''));
$clave = (string) ($_POST['contrasena'] ?? '');
$repetir = (string) ($_POST['repetir'] ?? '');

if (mb_strlen($institucion) < 3 || mb_strlen($institucion) > 150) {
    $errores[] = 'El nombre de la institución debe tener entre 3 y 150 caracteres.';
}
foreach (['nombre' => $nombre, 'apellido' => $apellido] as $campo => $valor) {
    if (mb_strlen($valor) < 2 || mb_strlen($valor) > 100 || !preg_match("/^[\p{L}][\p{L} '.-]*$/u", $valor)) {
        $errores[] = "Indique un $campo válido (solo letras, de 2 a 100 caracteres).";
    }
}
if (!preg_match('/^\d{7,8}$/', $cedula)) {
    $errores[] = 'El identificador de usuario es la cédula: 7 u 8 dígitos, sin puntos ni guion.';
}
if ($email !== '' && (mb_strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
    $errores[] = 'El correo electrónico no es válido.';
}

// Política de la cuenta principal: la del sistema (seguridad.contrasena_min) con un mínimo de 12
// caracteres y 3 tipos de caracteres, porque es la cuenta con más privilegios de la instalación.
$minimo = max(12, Parametros::entero('seguridad.contrasena_min'));
$clases = (int) preg_match('/[a-z]/', $clave) + (int) preg_match('/[A-Z]/', $clave) + (int) preg_match('/\d/', $clave) + (int) preg_match('/[^A-Za-z0-9]/', $clave);
if (mb_strlen($clave) < $minimo || mb_strlen($clave) > 200) {
    $errores[] = "La contraseña debe tener al menos $minimo caracteres.";
} elseif ($clases < 3) {
    $errores[] = 'La contraseña debe combinar al menos 3 de estos tipos: minúsculas, mayúsculas, números y símbolos.';
} elseif (preg_match('/^(.)\1+$/', $clave) || ($cedula !== '' && str_contains($clave, $cedula))
    || ($nombre !== '' && mb_strlen($nombre) >= 3 && str_contains(mb_strtolower($clave), mb_strtolower($nombre)))) {
    $errores[] = 'La contraseña no puede contener la cédula ni el nombre, ni repetir un único carácter.';
}
if ($clave !== $repetir) {
    $errores[] = 'La contraseña y su confirmación no coinciden.';
}

$areas = $lista('areas', 150);
$categorias = $lista('categorias', 150);
$lugares = $lista('lugares', 150);
if ($categorias === []) {
    $errores[] = 'Indique al menos una categoría de documentos (servicio o especialidad).';
}
if (count($areas) > 200 || count($categorias) > 300 || count($lugares) > 300) {
    $errores[] = 'Demasiados elementos en los catálogos iniciales.';
}

$limites = [
    'seguridad.contrasena_min' => [8, 64], 'seguridad.login_max_intentos' => [3, 20], 'seguridad.login_bloqueo_min' => [1, 1440],
    'seguridad.sesion_inactividad_min' => [5, 480], 'encuestas.umbral_minimo' => [1, 50], 'traslados.duracion_estimada_min' => [15, 1440],
];
$parametros = [];
foreach ($limites as $clave_p => [$min, $max]) {
    $v = trim((string) ($_POST['param'][$clave_p] ?? ''));
    if (!preg_match('/^\d{1,6}$/', $v) || (int) $v < $min || (int) $v > $max) {
        $errores[] = "El parámetro $clave_p debe estar entre $min y $max.";
    } else {
        $parametros[$clave_p] = $v;
    }
}
$parametros['traslados.exigir_acompanante'] = ($_POST['param']['traslados.exigir_acompanante'] ?? '1') === '0' ? '0' : '1';

if ($errores !== []) {
    Http::json(false, implode(' ', array_slice($errores, 0, 6)), ['errores' => $errores], 422);
}

// ------------------------------------------------------------------ alta, en una sola transacción
$pdo = Conexion::obtenerConexion();
$pdo->beginTransaction();
try {
    $estado = $pdo->prepare('SELECT valor FROM configuracion WHERE clave = :c FOR UPDATE');
    $estado->execute([':c' => EstadoInstalacion::ESTADO]);
    if ($estado->fetchColumn() !== 'pendiente') {
        $pdo->rollBack();
        Http::json(false, 'Esta instalación ya fue inicializada.', ['redirigir' => '/index.php'], 409);
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM usuario')->fetchColumn() !== 0) {
        $pdo->rollBack();
        Auditoria::registrarSeguro('instalacion.rechazada', 'usuario', null, 'La base ya tiene usuarios: el asistente no crea administradores sobre una base en uso');
        Http::json(false, 'La base de datos ya tiene usuarios. El asistente solo funciona sobre una instalación limpia.', [], 409);
    }

    $u = $pdo->prepare('INSERT INTO usuario (cedula, contrasena, nombre, apellido, email, activo, id_area, fecha_alta, debe_cambiar_contrasena)
                        VALUES (:c, :h, :n, :a, :e, 1, NULL, NOW(), 0)');
    $u->execute([':c' => $cedula, ':h' => password_hash($clave, PASSWORD_DEFAULT), ':n' => $nombre, ':a' => $apellido, ':e' => $email !== '' ? $email : null]);
    $idAdmin = (int) $pdo->lastInsertId();
    $rol = (int) $pdo->query("SELECT id_rol FROM rol WHERE codigo = 'ADMIN_GENERAL'")->fetchColumn();
    if ($rol < 1) {
        throw new RuntimeException('No existe el rol ADMIN_GENERAL: la base no tiene las migraciones aplicadas.');
    }
    $pdo->prepare("INSERT INTO usuario_rol (id_usuario, id_rol, id_area, motivo) VALUES (:u, :r, NULL, 'Administrador principal creado por el asistente de instalación')")
        ->execute([':u' => $idAdmin, ':r' => $rol]);

    // Catálogos: se agregan los nuevos; las categorías que no se conservaron quedan inactivas (no se borran)
    $insArea = $pdo->prepare('INSERT INTO area (nombre, activo) VALUES (:n, 1) ON DUPLICATE KEY UPDATE activo = 1');
    foreach ($areas as $n) {
        $insArea->execute([':n' => $n]);
    }
    $existentes = $pdo->query('SELECT id_categoria, nombre_categoria FROM categoria')->fetchAll(PDO::FETCH_KEY_PAIR);
    $porNombre = [];
    foreach ($existentes as $id => $n) {
        $porNombre[mb_strtolower($n)] = (int) $id;
    }
    $conservar = [];
    $nuevas = [];
    foreach ($categorias as $n) {
        if (isset($porNombre[mb_strtolower($n)])) {
            $conservar[] = $porNombre[mb_strtolower($n)];
        } else {
            $nuevas[] = $n;
        }
    }
    // Primero se desactivan las existentes que no se conservaron; después se agregan las nuevas
    $pdo->exec('UPDATE categoria SET activo = 0' . ($conservar !== [] ? ' WHERE id_categoria NOT IN (' . implode(',', array_map('intval', $conservar)) . ')' : ''));
    if ($conservar !== []) {
        $pdo->exec('UPDATE categoria SET activo = 1 WHERE id_categoria IN (' . implode(',', array_map('intval', $conservar)) . ')');
    }
    $insCat = $pdo->prepare('INSERT INTO categoria (nombre_categoria, activo) VALUES (:n, 1)');
    foreach ($nuevas as $n) {
        $insCat->execute([':n' => $n]);
    }
    $buscaLugar = $pdo->prepare('SELECT COUNT(*) FROM ubicacion WHERE es_institucional = 1 AND nombre = :n');
    $insLugar = $pdo->prepare('INSERT INTO ubicacion (nombre, es_institucional, activo, creado_por) VALUES (:n, 1, 1, :u)');
    foreach ($lugares as $n) {
        $buscaLugar->execute([':n' => $n]);
        if ((int) $buscaLugar->fetchColumn() === 0) {
            $insLugar->execute([':n' => $n, ':u' => $idAdmin]);
        }
    }

    $upd = $pdo->prepare('UPDATE configuracion SET valor = :v, actualizado_por = :u, fecha_actualizacion = NOW() WHERE clave = :c');
    foreach ($parametros as $c => $v) {
        $upd->execute([':v' => $v, ':u' => $idAdmin, ':c' => $c]);
    }
    EstadoInstalacion::guardar('institucion.nombre', $institucion, 'texto', 'Nombre de la institución que se muestra en pantallas, páginas públicas y códigos QR.');
    EstadoInstalacion::guardar(EstadoInstalacion::CODIGO, '');           // el código de un solo uso deja de existir
    EstadoInstalacion::guardar(EstadoInstalacion::ESTADO, 'inicializada');
    EstadoInstalacion::guardar('sistema.instalacion_fecha', date('Y-m-d H:i:s'));

    Auditoria::registrar('instalacion.inicializar', 'usuario', $idAdmin, null, [
        'institucion' => $institucion, 'administrador' => $cedula, 'areas' => count($areas),
        'categorias' => count($categorias), 'lugares' => count($lugares), 'parametros' => $parametros,
    ], 'Asistente de primera instalación', 'ok', $idAdmin);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e instanceof PDOException && ($e->errorInfo[1] ?? 0) === 1062) {
        Http::json(false, 'Hay datos repetidos (cédula, correo o nombre de categoría). Revíselos.', [], 422);
    }
    throw $e;
}

Parametros::limpiarCache();
$_SESSION = [];
session_regenerate_id(true);
Http::json(true, 'La instalación quedó configurada. Ya puede ingresar con la cédula y la contraseña del administrador.', ['redirigir' => '/index.php']);
