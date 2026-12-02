<?php
/*
 * TEXTOS NEUTROS PARA LA INSTANCIA COMPARTIDA (2.0.5).
 * Quita de los DATOS de prueba las etiquetas «ficticio», «de ejemplo» y similares que se veían en
 * cada registro. El carácter no real de los datos queda indicado por un único aviso en la barra
 * superior («Entorno de validación») y por el encabezado de los PDF («sin validez institucional»).
 *
 * - Solo reemplaza textos exactos y conocidos (lista $REEMPLAZOS); no cambia ids, relaciones,
 *   fechas, permisos ni contraseñas. Es idempotente: ejecutarlo dos veces no cambia nada más.
 * - NO toca la tabla `auditoria` (es de solo inserción y conserva lo que ocurrió) ni columnas JSON.
 * - Uso: lo llama la semilla en modo demo, o por consola sobre una instancia existente:
 *     SIGSM_MIGRA_USER=… SIGSM_MIGRA_PASS=… php database/datos-prueba/textos-neutros.php [--aplicar]
 *   Sin --aplicar solo informa qué cambiaría (simulación).
 */
declare(strict_types=1);

const REEMPLAZOS_NEUTROS = [
    ' (verificación de despliegue, ficticio)' => ' (verificación de despliegue)',   // creadas por verificar-demo.php hasta 2.0.5
    ' (dato ficticio)' => '',
    '(dato ficticio)' => '',
    ' (ficticio)' => '',
    'Documento de ejemplo con contenido ficticio.' => 'Documento sin validez institucional (entorno de validación).',
    'Área ficticia de ejemplo' => 'Área del entorno de validación',
    'Carga ficticia de historial' => 'Carga de historial',
    'lote ficticio ' => 'lote ',
    'Unidad ficticia' => '',
    'Calle Ficticia' => 'Calle Uno',
    'Ficticio ' => '',                // apellidos de pacientes: «Ficticio Once» → «Once»
    '@ejemplo.invalid' => '@validacion.invalid',
];

/** Columnas de texto candidatas (sin auditoría, contraseñas ni JSON). */
function columnasTexto(PDO $pdo): array
{
    return $pdo->query("SELECT table_name AS t, column_name AS c FROM information_schema.columns
                         WHERE table_schema = DATABASE() AND data_type IN ('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext')
                           AND table_name NOT IN ('auditoria') AND column_name NOT IN ('contrasena')
                           AND table_name IN (SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE')")
        ->fetchAll(PDO::FETCH_ASSOC);
}

/** Aplica (o simula) los reemplazos. Devuelve [tabla.columna => filas afectadas] y el resto encontrado. */
function neutralizarTextos(PDO $pdo, bool $aplicar = true): array
{
    $cambios = [];
    foreach (columnasTexto($pdo) as ['t' => $t, 'c' => $c]) {
        $col = '`' . str_replace('`', '', $c) . '`';
        $tab = '`' . str_replace('`', '', $t) . '`';
        $expr = $col;
        $donde = [];
        $p = [];
        $i = 0;
        foreach (REEMPLAZOS_NEUTROS as $de => $a) {
            $expr = "REPLACE($expr, :d$i, :a$i)";
            $p[":d$i"] = $de;
            $p[":a$i"] = $a;
            $donde[] = "INSTR(BINARY $col, BINARY :w$i) > 0";
            $p[":w$i"] = $de;
            $i++;
        }
        $where = '(' . implode(' OR ', $donde) . ')';
        $wp = array_filter($p, static fn ($k) => str_starts_with($k, ':w'), ARRAY_FILTER_USE_KEY);
        $n = $pdo->prepare("SELECT COUNT(*) FROM $tab WHERE $where");
        $n->execute($wp);
        $cantidad = (int) $n->fetchColumn();
        if ($cantidad === 0) {
            continue;
        }
        $cambios["$t.$c"] = $cantidad;
        if ($aplicar) {
            $pdo->prepare("UPDATE $tab SET $col = $expr WHERE $where")->execute($p);
        }
    }
    // Lo que todavía contenga las palabras (para revisar a mano; no se reemplaza a ciegas)
    $resto = [];
    foreach (columnasTexto($pdo) as ['t' => $t, 'c' => $c]) {
        $q = $pdo->query('SELECT COUNT(*) FROM `' . $t . '` WHERE `' . $c . "` REGEXP '(ficti|de ejemplo|\\\\bdemo\\\\b|demostraci)'");
        $k = (int) $q->fetchColumn();
        if ($k > 0) {
            $resto["$t.$c"] = $k;
        }
    }
    return ['cambios' => $cambios, 'resto' => $resto];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    $usuario = getenv('SIGSM_MIGRA_USER') ?: '';
    $clave = getenv('SIGSM_MIGRA_PASS');
    if ($usuario === '' || $clave === false) {
        fwrite(STDERR, "Faltan SIGSM_MIGRA_USER / SIGSM_MIGRA_PASS.\n");
        exit(1);
    }
    $pdo = new PDO('mysql:host=' . (getenv('SIGSM_DB_HOST') ?: 'localhost') . ';port=' . (getenv('SIGSM_DB_PORT') ?: '3306') . ';dbname=' . (getenv('SIGSM_DB_NAME') ?: 'database_clinicas') . ';charset=utf8mb4',
        $usuario, $clave, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $aplicar = in_array('--aplicar', $argv, true);
    if ($aplicar) {
        $pdo->beginTransaction();
    }
    $r = neutralizarTextos($pdo, $aplicar);
    if ($aplicar) {
        $pdo->commit();
    }
    echo ($aplicar ? 'Aplicado' : 'Simulación (use --aplicar para cambiar)') . "\n";
    foreach ($r['cambios'] as $k => $v) {
        echo "  $k: $v fila(s)\n";
    }
    echo 'Restan con esas palabras: ' . ($r['resto'] ? json_encode($r['resto']) : 'ninguna') . "\n";
}
