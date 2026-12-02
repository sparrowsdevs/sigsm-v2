<?php
/*
 * Administración de usuarios y asignaciones de rol (JSON, POST, CSRF).
 *
 * Prevención de escalamiento de privilegios:
 *  - nadie puede modificar sus propias asignaciones ni suspenderse;
 *  - un rol que incluye permisos "admin.*" solo lo otorga/revoca quien posee TODOS esos
 *    permisos administrativos con alcance global;
 *  - con alcance de área, solo se actúa sobre usuarios del área y asignaciones de esa área,
 *    y nunca sobre usuarios que tengan permisos administrativos;
 *  - no se puede dejar al sistema sin Administrador general activo;
 *  - todo cambio queda auditado con valores anteriores y posteriores, y la sesión del
 *    usuario afectado recarga sus permisos (o se cierra) en su próximo request.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';

$auth = new AuthController();
$accion = $auth->iniciarEndpoint([
    'detalle' => 'admin.usuario.ver',
    'crear' => 'admin.usuario.gestionar',
    'actualizar' => 'admin.usuario.gestionar',
    'suspender' => 'admin.usuario.bloquear',
    'reactivar' => 'admin.usuario.bloquear',
    'otorgar' => 'admin.asignacion.gestionar',
    'revocar' => 'admin.asignacion.gestionar',
], 'usuarios');

$modelo = new UsuarioModelo();
$pdo = Conexion::obtenerConexion();
$yo = $auth->idUsuario();
$entero = static fn (mixed $v): int => preg_match('/^[1-9]\d{0,9}$/', trim((string) $v)) ? (int) $v : 0;

/** Carga el usuario destino y verifica que esté dentro del alcance del permiso. */
function usuarioEnAlcance(UsuarioModelo $modelo, int $id, string $permiso): array
{
    $u = $id > 0 ? $modelo->buscarPorId($id) : false;
    if ($u === false || !Autorizacion::dentroDeAlcance($permiso, null, $u['id_area'] === null ? null : (int) $u['id_area'])) {
        Http::json(false, 'El usuario no existe o no está dentro de su alcance.', [], 404);
    }
    return $u;
}

/** ¿El usuario tiene hoy algún permiso administrativo? */
function tienePermisosAdmin(PDO $pdo, int $idUsuario): bool
{
    $c = $pdo->prepare(
        "SELECT COUNT(*) FROM usuario_rol ur INNER JOIN rol_permiso rp ON rp.id_rol = ur.id_rol
           INNER JOIN permiso p ON p.id_permiso = rp.id_permiso
          WHERE ur.id_usuario = :u AND ur.fecha_revocacion IS NULL AND (ur.vigente_hasta IS NULL OR ur.vigente_hasta > NOW())
            AND p.codigo LIKE 'admin.%'"
    );
    $c->execute([':u' => $idUsuario]);
    return (int) $c->fetchColumn() > 0;
}

/** Verifica que el actor pueda otorgar/revocar el rol indicado en el área indicada. */
function verificarPuedeAsignar(UsuarioModelo $modelo, int $idRol, ?int $idArea): void
{
    $permisosRol = $modelo->permisosDeRol($idRol);
    $admin = array_filter($permisosRol, static fn ($p) => str_starts_with($p, 'admin.'));
    foreach ($admin as $p) {
        if (Autorizacion::alcance($p) !== Autorizacion::GLOBAL) {
            Auditoria::registrarSeguro('asignacion.escalamiento_bloqueado', 'rol', $idRol, "El actor no posee $p con alcance global");
            Http::json(false, 'No puede otorgar ni revocar un rol administrativo que incluye permisos que usted no posee con alcance global.', [], 403);
        }
    }
    if (Autorizacion::alcance('admin.asignacion.gestionar') !== Autorizacion::GLOBAL) {
        if ($idArea === null || !in_array($idArea, Autorizacion::areas('admin.asignacion.gestionar'), true)) {
            Http::json(false, 'Con alcance de área solo puede asignar roles limitados a su área.', [], 403);
        }
    }
}

$datosUsuario = static function () use ($entero): array {
    $nombre = trim(preg_replace('/\s+/', ' ', (string) ($_POST['nombre'] ?? '')));
    $apellido = trim(preg_replace('/\s+/', ' ', (string) ($_POST['apellido'] ?? '')));
    $email = trim((string) ($_POST['email'] ?? ''));
    foreach ([['nombre', $nombre], ['apellido', $apellido]] as [$campo, $valor]) {
        if (!preg_match("/^[\p{L}][\p{L}' .()-]{1,99}$/u", $valor)) {
            throw new ReglaDeNegocioException("Ingrese un $campo válido.");
        }
    }
    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
        throw new ReglaDeNegocioException('El email no es válido.');
    }
    $idArea = $entero($_POST['id_area'] ?? '');
    return ['nombre' => $nombre, 'apellido' => $apellido, 'email' => $email !== '' ? $email : null, 'id_area' => $idArea ?: null];
};

switch ($accion) {
    case 'detalle':
        $u = usuarioEnAlcance($modelo, $entero($_POST['id_usuario'] ?? ''), 'admin.usuario.ver');
        Http::json(true, '', ['usuario' => $u, 'asignaciones' => Autorizacion::puede('admin.asignacion.gestionar') || $yo === (int) $u['id_usuario'] ? $modelo->asignaciones((int) $u['id_usuario']) : []]);

    case 'crear':
        $cedula = preg_replace('/\D/', '', (string) ($_POST['cedula'] ?? ''));
        if (!preg_match('/^\d{7,8}$/', $cedula)) {
            Http::json(false, 'La cédula debe tener 7 u 8 dígitos.');
        }
        $d = $datosUsuario();
        $clave = (string) ($_POST['contrasena'] ?? '');
        $min = Parametros::entero('seguridad.contrasena_min');
        if (mb_strlen($clave) < $min || mb_strlen($clave) > 200) {
            Http::json(false, "La contraseña inicial debe tener al menos $min caracteres.");
        }
        try {
            $id = $modelo->crear($d + ['cedula' => $cedula, 'contrasena' => $clave, 'debe_cambiar_contrasena' => true]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                Http::json(false, 'Ya existe un usuario con esa cédula o email.');
            }
            throw $e;
        }
        Auditoria::registrar('usuario.crear', 'usuario', $id, null, ['cedula' => '…' . substr($cedula, -3), 'nombre' => $d['nombre'] . ' ' . $d['apellido'], 'id_area' => $d['id_area']]);
        Http::json(true, 'Usuario creado. Deberá cambiar la contraseña en su primer ingreso. Asígnele los roles que correspondan.', ['id_usuario' => $id]);

    case 'actualizar':
        $u = usuarioEnAlcance($modelo, $entero($_POST['id_usuario'] ?? ''), 'admin.usuario.gestionar');
        $d = $datosUsuario();
        $clave = (string) ($_POST['contrasena'] ?? '');
        if ($clave !== '') {
            $min = Parametros::entero('seguridad.contrasena_min');
            if (mb_strlen($clave) < $min) {
                Http::json(false, "La contraseña debe tener al menos $min caracteres.");
            }
        }
        try {
            $modelo->actualizarDatos((int) $u['id_usuario'], $d + ['contrasena' => $clave]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                Http::json(false, 'El email ya está en uso por otro usuario.');
            }
            throw $e;
        }
        Auditoria::registrar('usuario.editar', 'usuario', (int) $u['id_usuario'],
            ['nombre' => $u['nombre'], 'apellido' => $u['apellido'], 'email' => $u['email'], 'id_area' => $u['id_area']],
            ['nombre' => $d['nombre'], 'apellido' => $d['apellido'], 'email' => $d['email'], 'id_area' => $d['id_area'], 'contrasena_restablecida' => $clave !== '']);
        Http::json(true, 'Usuario actualizado.' . ($clave !== '' ? ' Deberá cambiar la contraseña en su próximo ingreso.' : ''));

    case 'suspender':
    case 'reactivar':
        $u = usuarioEnAlcance($modelo, $entero($_POST['id_usuario'] ?? ''), 'admin.usuario.bloquear');
        $idU = (int) $u['id_usuario'];
        if ($idU === $yo) {
            Http::json(false, 'No puede cambiar el estado de su propia cuenta.', [], 403);
        }
        if (Autorizacion::alcance('admin.usuario.bloquear') !== Autorizacion::GLOBAL && tienePermisosAdmin($pdo, $idU)) {
            Http::json(false, 'Con alcance de área no puede suspender a usuarios con permisos administrativos.', [], 403);
        }
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        if ($accion === 'suspender') {
            if (mb_strlen($motivo) < 5) {
                Http::json(false, 'Indique el motivo de la suspensión (al menos 5 caracteres).');
            }
            $esAdmin = in_array('ADMIN_GENERAL', array_column(array_filter($modelo->asignaciones($idU), static fn ($a) => $a['situacion'] === 'vigente'), 'codigo'), true);
            if ($esAdmin && $modelo->contarAdministradoresGenerales() <= 1) {
                Http::json(false, 'No se puede suspender al último Administrador general activo.', [], 409);
            }
        }
        $modelo->cambiarEstado($idU, $accion === 'reactivar', $motivo !== '' ? mb_substr($motivo, 0, 255) : null);
        Auditoria::registrar('usuario.' . $accion, 'usuario', $idU, ['activo' => (bool) $u['activo']], ['activo' => $accion === 'reactivar'], $motivo ?: null);
        Http::json(true, $accion === 'suspender' ? 'Usuario suspendido. Su sesión abierta se cerrará en su próximo movimiento.' : 'Usuario reactivado.');

    case 'otorgar':
        $u = usuarioEnAlcance($modelo, $entero($_POST['id_usuario'] ?? ''), 'admin.asignacion.gestionar');
        $idU = (int) $u['id_usuario'];
        if ($idU === $yo) {
            Http::json(false, 'No puede modificar sus propias asignaciones: debe hacerlo otro administrador.', [], 403);
        }
        $idRol = $entero($_POST['id_rol'] ?? '');
        $roles = array_column($modelo->obtenerRolesDisponibles(), null, 'id_rol');
        if (!isset($roles[$idRol])) {
            Http::json(false, 'Seleccione un rol válido.');
        }
        $idArea = $entero($_POST['id_area'] ?? '') ?: null;
        if ($idArea !== null && !in_array($idArea, array_map('intval', array_column($modelo->listarAreas(), 'id_area')), true)) {
            Http::json(false, 'Área no válida.');
        }
        verificarPuedeAsignar($modelo, $idRol, $idArea);
        $leerFecha = static function (string $campo): ?string {
            $texto = (string) ($_POST[$campo] ?? '');
            if ($texto === '') {
                return null;
            }
            $f = Fechas::diaHora($texto);
            if ($f === null || !Fechas::dentroDeLimites($f, Fechas::maximoCalendario())) {
                Http::json(false, 'Fecha de vigencia no válida (admitida hasta el ' . Fechas::maximoCalendario()->format('d/m/Y') . ').');
            }
            return $f->format('Y-m-d H:i:s');
        };
        $desde = $leerFecha('vigente_desde');
        $hasta = $leerFecha('vigente_hasta');
        if ($hasta !== null && strtotime($hasta) <= max(time(), $desde ? strtotime($desde) : 0)) {
            Http::json(false, 'El fin de la vigencia debe ser posterior al inicio y al momento actual.');
        }
        if ($modelo->existeAsignacionActiva($idU, $idRol, $idArea)) {
            Http::json(false, 'El usuario ya tiene ese rol' . ($idArea ? ' en esa área' : '') . ' (vigente o programado).');
        }
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        $id = $modelo->otorgarRol($idU, $idRol, $idArea, $desde, $hasta, $yo, $motivo !== '' ? mb_substr($motivo, 0, 255) : null);
        Auditoria::registrar('asignacion.otorgar', 'usuario_rol', $id, null, [
            'id_usuario' => $idU, 'rol' => $roles[$idRol]['codigo'], 'id_area' => $idArea, 'vigente_desde' => $desde, 'vigente_hasta' => $hasta,
        ], $motivo ?: null);
        Http::json(true, 'Rol «' . $roles[$idRol]['nombre_rol'] . '» otorgado' . ($hasta ? ' hasta el ' . date('d/m/Y H:i', strtotime($hasta)) : '') . '.');

    case 'revocar':
        $asig = $modelo->buscarAsignacion($entero($_POST['id_asignacion'] ?? ''));
        if ($asig === false || $asig['fecha_revocacion'] !== null) {
            Http::json(false, 'La asignación no existe o ya fue revocada.', [], 404);
        }
        $u = usuarioEnAlcance($modelo, (int) $asig['id_usuario'], 'admin.asignacion.gestionar');
        if ((int) $u['id_usuario'] === $yo) {
            Http::json(false, 'No puede modificar sus propias asignaciones: debe hacerlo otro administrador.', [], 403);
        }
        verificarPuedeAsignar($modelo, (int) $asig['id_rol'], $asig['id_area'] === null ? null : (int) $asig['id_area']);
        if ($asig['codigo'] === 'ADMIN_GENERAL' && $u['activo'] && $modelo->contarAdministradoresGenerales() <= 1) {
            Http::json(false, 'No se puede revocar el rol al último Administrador general activo.', [], 409);
        }
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        if (mb_strlen($motivo) < 3) {
            Http::json(false, 'Indique el motivo de la revocación.');
        }
        $modelo->revocarAsignacion((int) $asig['id_asignacion'], $yo, mb_substr($motivo, 0, 200));
        Autorizacion::invalidar((int) $u['id_usuario']);
        Auditoria::registrar('asignacion.revocar', 'usuario_rol', (int) $asig['id_asignacion'],
            ['id_usuario' => (int) $u['id_usuario'], 'rol' => $asig['codigo'], 'id_area' => $asig['id_area']], null, $motivo);
        Http::json(true, 'Rol «' . $asig['nombre_rol'] . '» revocado. El cambio rige desde el próximo movimiento del usuario.');
}
