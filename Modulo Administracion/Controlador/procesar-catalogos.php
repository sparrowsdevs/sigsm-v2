<?php
/* Catálogos, configuración y módulos (JSON, POST, CSRF). Solo admin.catalogo.gestionar. */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/Catalogos.php';

$auth = new AuthController();
$accion = $auth->iniciarEndpoint([
    'guardar' => 'admin.catalogo.gestionar', 'activar' => 'admin.catalogo.gestionar',
    'configuracion' => 'admin.catalogo.gestionar', 'modulo' => 'admin.catalogo.gestionar',
], 'catalogos');
$pdo = Conexion::obtenerConexion();
$defs = Catalogos::definiciones();
$entero = static fn (mixed $v): int => preg_match('/^[1-9]\d{0,9}$/', trim((string) $v)) ? (int) $v : 0;

switch ($accion) {
    case 'guardar':
    case 'activar':
        $clave = (string) ($_POST['catalogo'] ?? '');
        if (!isset($defs[$clave])) {
            Http::json(false, 'Catálogo no válido.', [], 400);
        }
        $def = $defs[$clave];
        $id = $entero($_POST['id'] ?? '');
        $filtro = isset($def['filtro']) ? ' AND ' . $def['filtro'] : '';
        $antes = null;
        if ($id > 0) {
            $c = $pdo->prepare("SELECT * FROM {$def['tabla']} WHERE {$def['id']} = :id$filtro");
            $c->execute([':id' => $id]);
            $antes = $c->fetch();
            if ($antes === false) {
                Http::json(false, 'El registro no existe.', [], 404);
            }
        }
        if ($accion === 'activar') {
            if ($antes === null) {
                Http::json(false, 'Registro no válido.');
            }
            $activo = ($_POST['activo'] ?? '') === '1';
            $pdo->prepare("UPDATE {$def['tabla']} SET {$def['activo']} = :a WHERE {$def['id']} = :id")->execute([':a' => $activo ? 1 : 0, ':id' => $id]);
            Auditoria::registrar("catalogo.$clave." . ($activo ? 'activar' : 'desactivar'), $def['tabla'], $id);
            Http::json(true, $activo ? 'Registro activado.' : 'Registro desactivado (se conserva en los históricos).');
        }
        $valores = Catalogos::valores($def, $_POST) + ($def['fijos'] ?? []);
        if ($clave === 'calendario_especial' && $id === 0) {
            $valores['creado_por'] = $auth->idUsuario();
        }
        try {
            if ($id > 0) {
                $sets = implode(', ', array_map(static fn ($c) => "$c = :$c", array_keys($valores)));
                $pdo->prepare("UPDATE {$def['tabla']} SET $sets WHERE {$def['id']} = :id_registro")->execute(array_combine(array_map(static fn ($c) => ":$c", array_keys($valores)), $valores) + [':id_registro' => $id]);
            } else {
                $cols = array_keys($valores);
                $pdo->prepare("INSERT INTO {$def['tabla']} (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_map(static fn ($c) => ":$c", $cols)) . ')')
                    ->execute(array_combine(array_map(static fn ($c) => ":$c", $cols), $valores));
                $id = (int) $pdo->lastInsertId();
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                Http::json(false, 'Ya existe un registro con ese nombre o código.');
            }
            throw $e;
        }
        Auditoria::registrar("catalogo.$clave." . ($antes ? 'editar' : 'crear'), $def['tabla'], $id, $antes ?: null, $valores);
        Http::json(true, $antes ? 'Registro actualizado.' : 'Registro creado.');

    case 'configuracion':
        $clave = (string) ($_POST['clave'] ?? '');
        $c = $pdo->prepare('SELECT * FROM configuracion WHERE clave = :c');
        $c->execute([':c' => $clave]);
        $cfg = $c->fetch();
        if ($cfg === false) {
            Http::json(false, 'Parámetro no válido.', [], 404);
        }
        $valor = trim((string) ($_POST['valor'] ?? ''));
        $limites = ['seguridad.contrasena_min' => [8, 64], 'seguridad.login_max_intentos' => [3, 20], 'seguridad.login_bloqueo_min' => [1, 1440],
            'seguridad.sesion_inactividad_min' => [5, 480], 'encuestas.umbral_minimo' => [1, 50], 'traslados.duracion_estimada_min' => [15, 1440]];
        if ($cfg['tipo'] === 'booleano' && !in_array($valor, ['0', '1'], true)) {
            Http::json(false, 'Valor no válido (0 o 1).');
        }
        if ($cfg['tipo'] === 'entero') {
            [$min, $max] = $limites[$clave] ?? [0, 100000];
            if (!preg_match('/^\d{1,6}$/', $valor) || (int) $valor < $min || (int) $valor > $max) {
                Http::json(false, "El valor debe estar entre $min y $max.");
            }
        }
        $pdo->prepare('UPDATE configuracion SET valor = :v, actualizado_por = :u, fecha_actualizacion = NOW() WHERE clave = :c')->execute([':v' => $valor, ':u' => $auth->idUsuario(), ':c' => $clave]);
        Auditoria::registrar('configuracion.cambiar', 'configuracion', $clave, ['valor' => $cfg['valor']], ['valor' => $valor]);
        Http::json(true, 'Parámetro actualizado.');

    case 'modulo':
        $id = $entero($_POST['id_modulo'] ?? '');
        $c = $pdo->prepare('SELECT * FROM modulo WHERE id_modulo = :m');
        $c->execute([':m' => $id]);
        $m = $c->fetch();
        if ($m === false) {
            Http::json(false, 'Módulo no válido.', [], 404);
        }
        $activo = ($_POST['activo'] ?? '') === '1';
        if ($m['codigo'] === 'admin' && !$activo) {
            Http::json(false, 'El módulo de Administración no se puede deshabilitar.', [], 409);
        }
        $pdo->prepare('UPDATE modulo SET activo = :a WHERE id_modulo = :m')->execute([':a' => $activo ? 1 : 0, ':m' => $id]);
        $pdo->exec('UPDATE usuario SET version_permisos = version_permisos + 1');
        Auditoria::registrar('modulo.' . ($activo ? 'habilitar' : 'deshabilitar'), 'modulo', $m['codigo'], ['activo' => (bool) $m['activo']], ['activo' => $activo]);
        Http::json(true, $activo ? "Módulo «{$m['nombre']}» habilitado." : "Módulo «{$m['nombre']}» deshabilitado para todos los usuarios.");
}
