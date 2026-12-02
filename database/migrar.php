<?php
/**
 * Ejecutor de migraciones de S.I.G.S.M. (solo línea de comandos).
 *
 * Uso (dentro del contenedor app):
 *   php database/migrar.php estado          Lista migraciones aplicadas y pendientes
 *   php database/migrar.php aplicar         Aplica todas las pendientes, en orden
 *   php database/migrar.php revertir [N]    Revierte la última (o las últimas N) usando NNNN_*.down.sql
 *
 * Conexión: usa SIGSM_MIGRA_USER / SIGSM_MIGRA_PASS (usuario con permisos DDL).
 * Nunca usa el usuario de la aplicación.
 *
 * IMPORTANTE: MySQL confirma implícitamente cada sentencia DDL, por lo que una
 * migración no es atómica. Antes de aplicar en un entorno con datos reales:
 * respaldo completo (mysqldump) y ensayo previo sobre una copia.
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
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '-03:00'",
]);

$pdo->exec('CREATE TABLE IF NOT EXISTS schema_version (
    version      VARCHAR(10)  NOT NULL PRIMARY KEY,
    nombre       VARCHAR(150) NOT NULL,
    aplicada_en  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    checksum     CHAR(64)     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$carpeta = __DIR__ . '/migraciones';
$archivos = glob($carpeta . '/[0-9][0-9][0-9][0-9]_*.sql') ?: [];
$migraciones = [];
foreach ($archivos as $archivo) {
    if (str_ends_with($archivo, '.down.sql')) {
        continue;
    }
    $nombre = basename($archivo, '.sql');
    $migraciones[substr($nombre, 0, 4)] = ['nombre' => $nombre, 'archivo' => $archivo];
}
ksort($migraciones);

$aplicadas = [];
foreach ($pdo->query('SELECT version, nombre, aplicada_en, checksum FROM schema_version ORDER BY version') as $fila) {
    $aplicadas[$fila['version']] = $fila;
}

/** Divide un script SQL en sentencias (separadas por ";" al final de línea). Ignora comentarios "--". */
function sentencias(string $sql): array
{
    $lineas = [];
    foreach (preg_split('/\R/', $sql) as $linea) {
        if (preg_match('/^\s*--/', $linea)) {
            continue;
        }
        $lineas[] = $linea;
    }
    $partes = preg_split('/;\s*(\R|$)/', implode("\n", $lineas));
    return array_values(array_filter(array_map('trim', $partes), static fn ($s) => $s !== ''));
}

function ejecutarScript(PDO $pdo, string $archivo): void
{
    foreach (sentencias((string) file_get_contents($archivo)) as $i => $sentencia) {
        // Guarda opcional: /* si-no-existe-indice tabla.indice */ SENTENCIA  → solo se ejecuta si el índice no existe
        if (preg_match('#^/\*\s*si-no-existe-indice\s+(\w+)\.(\w+)\s*\*/#', $sentencia, $g)) {
            $c = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?');
            $c->execute([$g[1], $g[2]]);
            if ((int) $c->fetchColumn() > 0) {
                continue;
            }
        }
        try {
            $pdo->exec($sentencia);
        } catch (PDOException $e) {
            throw new RuntimeException(sprintf(
                "Falló la sentencia #%d de %s:\n%s\n--> %s",
                $i + 1, basename($archivo), mb_substr($sentencia, 0, 400), $e->getMessage()
            ));
        }
    }
}

$comando = $argv[1] ?? 'estado';

switch ($comando) {
    case 'estado':
        foreach ($migraciones as $version => $m) {
            $estado = isset($aplicadas[$version]) ? 'APLICADA ' . $aplicadas[$version]['aplicada_en'] : 'pendiente';
            $alerta = isset($aplicadas[$version]) && $aplicadas[$version]['checksum'] !== hash_file('sha256', $m['archivo'])
                ? '  [!] el archivo cambió después de aplicarse' : '';
            echo str_pad($m['nombre'], 48) . $estado . $alerta . PHP_EOL;
        }
        break;

    case 'aplicar':
        $hubo = false;
        foreach ($migraciones as $version => $m) {
            if (isset($aplicadas[$version])) {
                continue;
            }
            echo "Aplicando {$m['nombre']} ... ";
            ejecutarScript($pdo, $m['archivo']);
            $registro = $pdo->prepare('INSERT INTO schema_version (version, nombre, checksum) VALUES (?, ?, ?)');
            $registro->execute([$version, $m['nombre'], hash_file('sha256', $m['archivo'])]);
            echo "OK\n";
            $hubo = true;
        }
        echo $hubo ? "Migraciones aplicadas.\n" : "No hay migraciones pendientes.\n";
        break;

    case 'revertir':
        $cantidad = max(1, (int) ($argv[2] ?? 1));
        $versiones = array_reverse(array_keys($aplicadas));
        foreach (array_slice($versiones, 0, $cantidad) as $version) {
            $nombre = $aplicadas[$version]['nombre'];
            $abajo = $carpeta . '/' . $nombre . '.down.sql';
            if (!is_file($abajo)) {
                fwrite(STDERR, "No existe $abajo: no se puede revertir $nombre.\n");
                exit(1);
            }
            echo "Revirtiendo $nombre ... ";
            ejecutarScript($pdo, $abajo);
            $pdo->prepare('DELETE FROM schema_version WHERE version = ?')->execute([$version]);
            echo "OK\n";
        }
        break;

    default:
        fwrite(STDERR, "Comando desconocido. Use: estado | aplicar | revertir [N]\n");
        exit(2);
}
