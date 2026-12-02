<?php
/*
 * Roles y permisos (JSON, POST, CSRF). Solo admin.rol.gestionar.
 * Cada cambio incrementa version_permisos de los usuarios con ese rol: su sesión
 * recalcula permisos en el próximo request. Se impide dejar al sistema sin administración.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';

$auth = new AuthController();
$accion = $auth->iniciarEndpoint(['permiso' => 'admin.rol.gestionar', 'crear' => 'admin.rol.gestionar', 'activar' => 'admin.rol.gestionar'], 'roles');
$pdo = Conexion::obtenerConexion();
$entero = static fn (mixed $v): int => preg_match('/^[1-9]\d{0,9}$/', trim((string) $v)) ? (int) $v : 0;

/** Permisos que el rol Administrador general no puede perder (evita quedar sin administración). */
const PERMISOS_ESENCIALES_ADMIN = ['admin.usuario.ver', 'admin.usuario.gestionar', 'admin.asignacion.gestionar', 'admin.rol.gestionar'];

function rol(PDO $pdo, int $id): array
{
    $c = $pdo->prepare('SELECT * FROM rol WHERE id_rol = :r');
    $c->execute([':r' => $id]);
    $r = $c->fetch();
    if ($r === false) {
        Http::json(false, 'El rol no existe.', [], 404);
    }
    return $r;
}

function invalidarPortadores(PDO $pdo, int $idRol): int
{
    $c = $pdo->prepare('UPDATE usuario SET version_permisos = version_permisos + 1 WHERE id_usuario IN (SELECT id_usuario FROM usuario_rol WHERE id_rol = :r AND fecha_revocacion IS NULL)');
    $c->execute([':r' => $idRol]);
    return $c->rowCount();
}

switch ($accion) {
    case 'permiso':
        $r = rol($pdo, $entero($_POST['id_rol'] ?? ''));
        $c = $pdo->prepare('SELECT * FROM permiso WHERE id_permiso = :p');
        $c->execute([':p' => $entero($_POST['id_permiso'] ?? '')]);
        $perm = $c->fetch();
        if ($perm === false) {
            Http::json(false, 'El permiso no existe.', [], 404);
        }
        $alcance = (string) ($_POST['alcance'] ?? '');
        if ($alcance !== '' && !in_array($alcance, ['propio', 'area', 'global'], true)) {
            Http::json(false, 'Alcance no válido.');
        }
        if ($alcance !== '' && !$perm['admite_alcance'] && $alcance !== 'global') {
            Http::json(false, 'Este permiso no admite alcance parcial.');
        }
        if ($r['codigo'] === 'ADMIN_GENERAL' && in_array($perm['codigo'], PERMISOS_ESENCIALES_ADMIN, true) && $alcance !== 'global') {
            Http::json(false, 'No se puede quitar ni limitar este permiso al Administrador general (el sistema quedaría sin administración).', [], 409);
        }
        $antes = $pdo->prepare('SELECT alcance FROM rol_permiso WHERE id_rol = :r AND id_permiso = :p');
        $antes->execute([':r' => $r['id_rol'], ':p' => $perm['id_permiso']]);
        $anterior = $antes->fetchColumn() ?: null;
        $pdo->beginTransaction();
        try {
            if ($alcance === '') {
                $pdo->prepare('DELETE FROM rol_permiso WHERE id_rol = :r AND id_permiso = :p')->execute([':r' => $r['id_rol'], ':p' => $perm['id_permiso']]);
            } else {
                $pdo->prepare('INSERT INTO rol_permiso (id_rol, id_permiso, alcance) VALUES (:r, :p, :a) ON DUPLICATE KEY UPDATE alcance = VALUES(alcance)')
                    ->execute([':r' => $r['id_rol'], ':p' => $perm['id_permiso'], ':a' => $alcance]);
            }
            $n = invalidarPortadores($pdo, (int) $r['id_rol']);
            Auditoria::registrar('rol.permiso', 'rol', (int) $r['id_rol'], ['permiso' => $perm['codigo'], 'alcance' => $anterior], ['permiso' => $perm['codigo'], 'alcance' => $alcance ?: null]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        Http::json(true, "Rol «{$r['nombre_rol']}» actualizado ($n usuario(s) afectados).");

    case 'crear':
        $codigo = strtoupper(trim((string) ($_POST['codigo'] ?? '')));
        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        $desc = trim((string) ($_POST['descripcion'] ?? ''));
        if (!preg_match('/^[A-Z][A-Z0-9_]{2,49}$/', $codigo)) {
            Http::json(false, 'El código debe tener entre 3 y 50 caracteres: mayúsculas, números o guion bajo (ej.: COORD_ENLACE).');
        }
        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 100 || mb_strlen($desc) > 255) {
            Http::json(false, 'Indique un nombre (3 a 100 caracteres) y una descripción de hasta 255.');
        }
        try {
            $pdo->prepare('INSERT INTO rol (codigo, nombre_rol, descripcion, activo, es_sistema) VALUES (:c, :n, :d, 1, 0)')->execute([':c' => $codigo, ':n' => $nombre, ':d' => $desc ?: null]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                Http::json(false, 'Ya existe un rol con ese código o nombre.');
            }
            throw $e;
        }
        $id = (int) $pdo->lastInsertId();
        Auditoria::registrar('rol.crear', 'rol', $id, null, ['codigo' => $codigo, 'nombre' => $nombre]);
        Http::json(true, 'Rol creado sin permisos. Asígnele permisos en la matriz.');

    case 'activar':
        $r = rol($pdo, $entero($_POST['id_rol'] ?? ''));
        $activo = ($_POST['activo'] ?? '') === '1';
        if ($r['codigo'] === 'ADMIN_GENERAL' && !$activo) {
            Http::json(false, 'El rol Administrador general no se puede desactivar.', [], 409);
        }
        $pdo->prepare('UPDATE rol SET activo = :a WHERE id_rol = :r')->execute([':a' => $activo ? 1 : 0, ':r' => $r['id_rol']]);
        $n = invalidarPortadores($pdo, (int) $r['id_rol']);
        Auditoria::registrar('rol.' . ($activo ? 'activar' : 'desactivar'), 'rol', (int) $r['id_rol'], ['activo' => (bool) $r['activo']], ['activo' => $activo]);
        Http::json(true, ($activo ? 'Rol activado' : 'Rol desactivado: deja de otorgar permisos') . " ($n usuario(s) afectados).");
}
