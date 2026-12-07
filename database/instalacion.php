<?php
/*
 * 2.0.8 — Preparación de una instalación institucional limpia (SOLO CONSOLA).
 *
 *   php database/instalacion.php estado
 *   php database/instalacion.php preparar-institucional [--codigo-archivo RUTA]
 *   php database/instalacion.php nuevo-codigo          [--codigo-archivo RUTA]
 *   php database/instalacion.php restablecer-contrasena CEDULA
 *
 * preparar-institucional parte de una base recién creada (esquema base + migraciones) y:
 *   - verifica que NO tenga datos operativos (solicitudes, traslados, documentos, encuestas, pacientes…)
 *     ni más usuarios que la cuenta inicial heredada de la V1 (cédula 12345678); si los tiene, se detiene;
 *   - quita esa cuenta inicial (tenía una contraseña predeterminada) y los ejemplos de la V1
 *     (2 vehículos y 3 ubicaciones de ejemplo); conserva tablas, catálogos, roles, permisos y parámetros;
 *   - deja la instalación «pendiente» y genera un CÓDIGO DE INSTALACIÓN de un solo uso
 *     (100 bits aleatorios; en la base se guarda solo su hash) que pide el asistente web.
 * nuevo-codigo reemplaza el código (por ejemplo, si se perdió) mientras la instalación siga pendiente.
 * restablecer-contrasena da una contraseña TEMPORAL a una cuenta (por ejemplo, el único administrador que
 *   olvidó la suya). Solo por consola: exige acceso al servidor. Obliga a cambiarla y queda auditado.
 *
 * Usa el usuario de migraciones (SIGSM_MIGRA_USER / SIGSM_MIGRA_PASS), igual que migrar.php.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$host = getenv('SIGSM_DB_HOST') ?: 'localhost';
$puerto = getenv('SIGSM_DB_PORT') ?: '3306';
$base = getenv('SIGSM_DB_NAME') ?: 'database_clinicas';
$usuario = getenv('SIGSM_MIGRA_USER') ?: '';
$clave = getenv('SIGSM_MIGRA_PASS');
if ($usuario === '' || $clave === false) {
    fwrite(STDERR, "Faltan SIGSM_MIGRA_USER / SIGSM_MIGRA_PASS.\n");
    exit(2);
}
$pdo = new PDO("mysql:host=$host;port=$puerto;dbname=$base;charset=utf8mb4", $usuario, $clave, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$comando = $argv[1] ?? 'estado';
$archivo = null;
for ($i = 2; $i < $argc; $i++) {
    if ($argv[$i] === '--codigo-archivo' && isset($argv[$i + 1])) {
        $archivo = $argv[++$i];
    }
}

$valor = static function (string $c) use ($pdo): ?string {
    $q = $pdo->prepare('SELECT valor FROM configuracion WHERE clave = :c');
    $q->execute([':c' => $c]);
    $v = $q->fetchColumn();
    return $v === false ? null : (string) $v;
};
$guardar = static function (string $c, string $v, string $tipo = 'texto', ?string $d = null) use ($pdo): void {
    $pdo->prepare('INSERT INTO configuracion (clave, valor, tipo, descripcion, fecha_actualizacion) VALUES (:c, :v, :t, :d, NOW())
                   ON DUPLICATE KEY UPDATE valor = VALUES(valor), fecha_actualizacion = NOW()')
        ->execute([':c' => $c, ':v' => $v, ':t' => $tipo, ':d' => $d]);
};
$contar = static fn (string $tabla): int => (int) $pdo->query("SELECT COUNT(*) FROM `$tabla`")->fetchColumn();

/** Genera, guarda (hash) y entrega el código de un solo uso. */
$emitirCodigo = static function () use ($guardar, $archivo): void {
    $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sin 0/O ni 1/I
    $codigo = '';
    for ($i = 0; $i < 20; $i++) {
        $codigo .= $alfabeto[random_int(0, 31)];
    }
    $guardar('sistema.instalacion_codigo', password_hash($codigo, PASSWORD_DEFAULT), 'texto', 'Hash del código de instalación de un solo uso (vacío una vez inicializada).');
    $guardar('sistema.instalacion_intentos', '0', 'entero', 'Intentos fallidos del código de instalación.');
    $guardar('sistema.instalacion_bloqueo_hasta', '', 'texto', 'Bloqueo temporal del asistente por intentos fallidos.');
    $legible = implode('-', str_split($codigo, 5));
    if ($archivo !== null) {
        $viejo = umask(0077);
        $ok = file_put_contents($archivo, "S.I.G.S.M. — Código de instalación (un solo uso)\n\n    $legible\n\n"
            . "Ábralo en el asistente: la primera vez que entre al sistema desde el navegador.\n"
            . "Una vez completado el asistente, el código deja de funcionar y este archivo puede borrarse.\n");
        umask($viejo);
        if ($ok === false) {
            fwrite(STDERR, "No se pudo escribir $archivo\n");
            exit(1);
        }
        @chmod($archivo, 0600);
        echo "Código de instalación guardado en: $archivo\n";
    }
    echo "CODIGO_INSTALACION=$legible\n";
};

switch ($comando) {
    case 'estado':
        $estado = $valor('sistema.instalacion_estado');
        echo 'Estado de instalación: ' . ($estado ?? 'sin asistente (instalación existente)') . "\n";
        echo 'Usuarios: ' . $contar('usuario') . ' · Documentos: ' . $contar('documento') . ' · Solicitudes: ' . $contar('solicitud_traslado') . "\n";
        echo 'Institución: ' . ($valor('institucion.nombre') ?? '(sin definir)') . "\n";
        exit(0);

    case 'nuevo-codigo':
        if ($valor('sistema.instalacion_estado') !== 'pendiente') {
            fwrite(STDERR, "La instalación no está pendiente: no se genera ningún código.\n");
            exit(1);
        }
        $emitirCodigo();
        exit(0);

    case 'preparar-institucional':
        $estado = $valor('sistema.instalacion_estado');
        if ($estado === 'inicializada') {
            fwrite(STDERR, "Esta instalación ya fue inicializada. No se modifica nada.\n");
            exit(1);
        }
        if ($estado === 'pendiente') {
            echo "La base ya está preparada y espera el asistente. No se cambió nada (para reemplazar el código: nuevo-codigo).\n";
            exit(0);
        }
        if ((int) $pdo->query("SELECT COUNT(*) FROM schema_version")->fetchColumn() < 7) {
            fwrite(STDERR, "Faltan migraciones: ejecute antes «php database/migrar.php aplicar».\n");
            exit(1);
        }
        $operativas = ['solicitud_traslado', 'traslado', 'historial_estado', 'documento', 'encuesta_documento', 'paciente',
                       'entrega', 'solicitud_confidencial', 'reserva_vehiculo', 'vehiculo_indisponibilidad'];
        $conDatos = array_filter($operativas, static fn ($t) => $contar($t) > 0);
        $otrosUsuarios = (int) $pdo->query("SELECT COUNT(*) FROM usuario WHERE cedula <> '12345678'")->fetchColumn();
        if ($conDatos !== [] || $otrosUsuarios > 0) {
            fwrite(STDERR, "La base tiene datos (" . implode(', ', $conDatos) . ($otrosUsuarios ? ", $otrosUsuarios usuario(s)" : '')
                . "). preparar-institucional solo trabaja sobre una base recién creada. No se modificó nada.\n");
            exit(1);
        }
        $pdo->beginTransaction();
        try {
            // Cuenta inicial heredada de la V1 (contraseña predeterminada): se elimina con sus asignaciones
            $ids = $pdo->query("SELECT id_usuario FROM usuario WHERE cedula = '12345678'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ids as $id) {
                $pdo->prepare('UPDATE configuracion SET actualizado_por = NULL WHERE actualizado_por = :u')->execute([':u' => $id]);
                $pdo->prepare('DELETE FROM auditoria WHERE id_usuario = :u')->execute([':u' => $id]);
                $pdo->prepare('DELETE FROM usuario_rol WHERE id_usuario = :u')->execute([':u' => $id]);
                $pdo->prepare('DELETE FROM usuario WHERE id_usuario = :u')->execute([':u' => $id]);
            }
            // Ejemplos de la V1: 2 vehículos y 3 ubicaciones
            $veh = $pdo->query("SELECT id_vehiculo FROM vehiculo WHERE matricula IN ('SAM-1234', 'SAM-5678')")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($veh as $v) {
                $pdo->prepare('DELETE FROM vehiculo_historial WHERE id_vehiculo = :v')->execute([':v' => $v]);
                $pdo->prepare('DELETE FROM vehiculo WHERE id_vehiculo = :v')->execute([':v' => $v]);
            }
            $pdo->exec("DELETE FROM ubicacion WHERE nombre IN ('Hospital de Clínicas - Emergencia', 'Hospital Maciel', 'Domicilio Paciente (Centro)')");
            $pdo->exec('DELETE FROM auditoria'); // la base nueva no tiene actividad: la auditoría empieza con el asistente
            $guardar('sistema.instalacion_estado', 'pendiente', 'texto', 'Estado del asistente de primera instalación (pendiente / inicializada).');
            $guardar('institucion.nombre', '', 'texto', 'Nombre de la institución que se muestra en pantallas, páginas públicas y códigos QR.');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            fwrite(STDERR, 'No se pudo preparar la base: ' . $e->getMessage() . "\n");
            exit(1);
        }
        echo "Base institucional preparada: sin usuarios, sin datos de prueba; catálogos y parámetros listos para configurar.\n";
        $emitirCodigo();
        exit(0);

    case 'restablecer-contrasena':
        $cedula = preg_replace('/\D/', '', $argv[2] ?? '') ?? '';
        $u = $pdo->prepare('SELECT id_usuario, activo FROM usuario WHERE cedula = :c');
        $u->execute([':c' => $cedula]);
        $fila = $u->fetch();
        if ($fila === false) {
            fwrite(STDERR, "No existe un usuario con la cédula indicada.\n");
            exit(1);
        }
        $alfabeto = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $temporal = '';
        for ($i = 0; $i < 14; $i++) {
            $temporal .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }
        $temporal .= '-' . random_int(10, 99) . '!';
        $pdo->prepare('UPDATE usuario SET contrasena = :h, debe_cambiar_contrasena = 1, intentos_fallidos = 0, bloqueado_hasta = NULL,
                       version_permisos = version_permisos + 1 WHERE id_usuario = :id')
            ->execute([':h' => password_hash($temporal, PASSWORD_DEFAULT), ':id' => $fila['id_usuario']]);
        $pdo->prepare("INSERT INTO auditoria (id_usuario, accion, entidad, id_entidad, motivo, resultado, ip)
                       VALUES (NULL, 'usuario.contrasena.restablecida_consola', 'usuario', :id, 'Contraseña temporal emitida por consola (instalacion.php)', 'ok', 'cli')")
            ->execute([':id' => $fila['id_usuario']]);
        echo "Contraseña temporal (debe cambiarse al ingresar): $temporal\n";
        if (!$fila['activo']) {
            echo "Atención: la cuenta está SUSPENDIDA; otro administrador debe reactivarla.\n";
        }
        exit(0);

    default:
        fwrite(STDERR, "Uso: php database/instalacion.php estado | preparar-institucional | nuevo-codigo [--codigo-archivo RUTA] | restablecer-contrasena CEDULA\n");
        exit(2);
}
