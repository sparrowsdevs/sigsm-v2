<?php
/*
 * Controlador transversal de autenticación y sesión.
 *
 * Seguridad (V2):
 *  - cookie de sesión HttpOnly, SameSite=Lax y Secure cuando la conexión es HTTPS;
 *  - regeneración del id de sesión al iniciar sesión (evita fijación de sesión);
 *  - control de intentos fallidos con bloqueo temporal (configurable);
 *  - REVALIDACIÓN EN CADA REQUEST: si el usuario fue suspendido, la sesión se cierra;
 *    si cambiaron sus roles/permisos (version_permisos) o venció una delegación, se recargan;
 *  - cierre por inactividad (configurable);
 *  - auditoría de inicios de sesión, fallos y cierres.
 */
declare(strict_types=1);

require_once __DIR__ . '/usuarioModelo.php';
require_once __DIR__ . '/../Seguridad/Http.php';
require_once __DIR__ . '/../Seguridad/Csrf.php';
require_once __DIR__ . '/../Permisos/Autorizacion.php';
require_once __DIR__ . '/../Auditoria/Auditoria.php';
require_once __DIR__ . '/../Configuracion/Parametros.php';
require_once __DIR__ . '/../Configuracion/Fechas.php';
require_once __DIR__ . '/../Vista General/paginacion.php';

class AuthController
{
    private UsuarioModelo $usuarioModelo;
    private ?bool $sesionVerificada = null;

    /** Hash ficticio para igualar tiempos cuando la cédula no existe. */
    private const HASH_FICTICIO = '$2y$10$pPdPB5BhQMFvXEKGx27XPeobfxMKS1AkWsQOneqILWj7y9tyfGyD.';

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name('sigsm_sesion');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => Http::esHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
        $this->usuarioModelo = new UsuarioModelo();
    }

    /**
     * Procesa el intento de login (cédula + contraseña).
     * @return array{exito:bool, mensaje:string}
     */
    public function iniciarSesion(string $cedula, string $contrasena): array
    {
        $generico = ['exito' => false, 'mensaje' => 'Cédula o contraseña incorrectas, o cuenta no habilitada.'];
        $usuario = $this->usuarioModelo->buscarParaLogin($cedula);

        if ($usuario === false) {
            password_verify($contrasena, self::HASH_FICTICIO);
            Auditoria::registrarSeguro('auth.login.fallido', 'usuario', null, 'Cédula no registrada (…' . substr($cedula, -3) . ')');
            return $generico;
        }
        $idUsuario = (int) $usuario['id_usuario'];

        if ($usuario['bloqueado_hasta'] !== null && strtotime($usuario['bloqueado_hasta']) > time()) {
            password_verify($contrasena, self::HASH_FICTICIO);
            Auditoria::registrarSeguro('auth.login.bloqueado', 'usuario', $idUsuario, 'Intento durante bloqueo temporal', 'denegado', $idUsuario);
            return ['exito' => false, 'mensaje' => 'Demasiados intentos fallidos. Intente nuevamente más tarde.'];
        }

        if (!password_verify($contrasena, $usuario['contrasena'])) {
            $bloqueado = $this->usuarioModelo->registrarIntentoFallido(
                $idUsuario,
                Parametros::entero('seguridad.login_max_intentos'),
                Parametros::entero('seguridad.login_bloqueo_min')
            );
            Auditoria::registrarSeguro('auth.login.fallido', 'usuario', $idUsuario, $bloqueado ? 'Contraseña incorrecta: cuenta bloqueada temporalmente' : 'Contraseña incorrecta', 'denegado', $idUsuario);
            return $bloqueado
                ? ['exito' => false, 'mensaje' => 'Demasiados intentos fallidos. Intente nuevamente más tarde.']
                : $generico;
        }

        if (!$usuario['activo']) {
            Auditoria::registrarSeguro('auth.login.inactivo', 'usuario', $idUsuario, 'Cuenta suspendida', 'denegado', $idUsuario);
            return $generico;
        }

        if (password_needs_rehash($usuario['contrasena'], PASSWORD_DEFAULT)) {
            $this->usuarioModelo->actualizarHash($idUsuario, password_hash($contrasena, PASSWORD_DEFAULT));
        }
        $this->usuarioModelo->registrarAccesoExitoso($idUsuario);

        // Nueva identidad de sesión: evita la fijación de sesión
        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['id_usuario'] = $idUsuario;
        $_SESSION['cedula'] = $usuario['cedula'];
        $_SESSION['nombre'] = $usuario['nombre'];
        $_SESSION['apellido'] = $usuario['apellido'];
        $_SESSION['debe_cambiar_contrasena'] = (bool) $usuario['debe_cambiar_contrasena'];
        $_SESSION['ultimo_uso'] = time();
        Autorizacion::cargarEnSesion($idUsuario, $usuario['id_area'] === null ? null : (int) $usuario['id_area'], (int) $usuario['version_permisos']);
        Csrf::regenerar();

        Auditoria::registrarSeguro('auth.login.ok', 'usuario', $idUsuario, null, 'ok', $idUsuario);
        return ['exito' => true, 'mensaje' => 'Inicio de sesión exitoso.'];
    }

    public function cerrarSesion(string $motivo = 'auth.logout'): void
    {
        if (isset($_SESSION['id_usuario'])) {
            Auditoria::registrarSeguro($motivo, 'usuario', (int) $_SESSION['id_usuario'], null, 'ok', (int) $_SESSION['id_usuario']);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    /**
     * Sesión válida en ESTE request: existe, no venció por inactividad y el usuario sigue activo.
     * Recarga permisos si cambiaron. Se evalúa una sola vez por request.
     */
    public function sesionActiva(): bool
    {
        if ($this->sesionVerificada !== null) {
            return $this->sesionVerificada;
        }
        if (!isset($_SESSION['id_usuario'])) {
            return $this->sesionVerificada = false;
        }

        $inactividad = max(5, Parametros::entero('seguridad.sesion_inactividad_min')) * 60;
        if (time() - (int) ($_SESSION['ultimo_uso'] ?? 0) > $inactividad) {
            $this->cerrarSesion('auth.sesion.expirada');
            $this->iniciarSesionVacia();
            $_SESSION['aviso_login'] = 'Su sesión se cerró por inactividad.';
            return $this->sesionVerificada = false;
        }

        $estado = $this->usuarioModelo->estadoSesion((int) $_SESSION['id_usuario']);
        if ($estado === false || !$estado['activo']) {
            $this->cerrarSesion('auth.sesion.revocada');
            $this->iniciarSesionVacia();
            $_SESSION['aviso_login'] = 'Su acceso fue revocado. Consulte con la administración.';
            return $this->sesionVerificada = false;
        }

        $vence = $_SESSION['permisos_recalcular_en'] ?? null;
        if ((int) $estado['version_permisos'] !== (int) ($_SESSION['permisos_version'] ?? -1)
            || ($vence !== null && strtotime($vence) <= time())
            || ($estado['id_area'] === null ? null : (int) $estado['id_area']) !== ($_SESSION['id_area'] ?? null)) {
            Autorizacion::cargarEnSesion((int) $_SESSION['id_usuario'], $estado['id_area'] === null ? null : (int) $estado['id_area'], (int) $estado['version_permisos']);
        }

        $_SESSION['ultimo_uso'] = time();
        return $this->sesionVerificada = true;
    }

    private function iniciarSesionVacia(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        session_regenerate_id(true);
    }

    public function idUsuario(): int
    {
        return (int) ($_SESSION['id_usuario'] ?? 0);
    }

    public function puede(string $permiso): bool
    {
        return $this->sesionActiva() && Autorizacion::puede($permiso);
    }

    public function puedeAlguno(array $permisos): bool
    {
        return $this->sesionActiva() && Autorizacion::puedeAlguno($permisos);
    }

    /**
     * Protege una VISTA. Sin sesión: redirige al login (recordando la página).
     * Sin permiso: página 403 dentro del diseño del sistema.
     * $permisos: string o lista (alcanza con uno). null = solo sesión.
     */
    public function protegerVista(string|array|null $permisos = null): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');

        if (!$this->sesionActiva()) {
            $volver = Http::rutaInternaSegura($_SERVER['REQUEST_URI'] ?? null);
            header('Location: /index.php' . ($volver !== null ? '?volver=' . rawurlencode($volver) : ''));
            exit;
        }
        if ($permisos === null) {
            return;
        }
        $lista = (array) $permisos;
        if (!Autorizacion::puedeAlguno($lista)) {
            Auditoria::registrarSeguro('acceso.denegado', 'vista', null, ($_SERVER['SCRIPT_NAME'] ?? '') . ' requiere ' . implode('|', $lista));
            http_response_code(403);
            $auth = $this;
            require __DIR__ . '/../Vista General/sin-permiso.php';
            exit;
        }
    }

    /** Compatibilidad con V1: protegerRuta(null) = solo sesión. Ya no se usa por nombre de rol. */
    public function protegerRuta(?string $permiso = null, string $rutaLogin = '/index.php'): void
    {
        $this->protegerVista($permiso);
    }

    /** Compatibilidad: ¿tiene un rol vigente con ese código o nombre? Las decisiones nuevas usan permisos. */
    public function tieneRol(string $rol): bool
    {
        if (!$this->sesionActiva()) {
            return false;
        }
        foreach ($_SESSION['roles_vigentes'] ?? [] as $r) {
            if (strcasecmp($r['codigo'], $rol) === 0 || strcasecmp($r['nombre_rol'], $rol) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Inicializa un ENDPOINT JSON: sesión válida, método POST, CSRF y permiso de la acción.
     * $mapa: accion => permiso (string) | lista de permisos (alcanza con uno).
     * Devuelve el nombre de la acción autorizada. Acciones no declaradas: denegadas.
     */
    public function iniciarEndpoint(array $mapa, string $contexto): string
    {
        Http::manejarErroresJson($contexto);
        header('Cache-Control: no-store');

        if (!$this->sesionActiva()) {
            Http::json(false, 'Su sesión expiró. Vuelva a iniciar sesión.', ['sesion' => false], 401);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            Http::json(false, 'Método no permitido.', [], 405);
        }
        if (!Csrf::valido()) {
            Auditoria::registrarSeguro('acceso.csrf_invalido', 'endpoint', $contexto);
            Http::json(false, 'La página caducó. Recárguela e intente nuevamente.', [], 403);
        }
        $accion = is_string($_POST['accion'] ?? null) ? $_POST['accion'] : '';
        if (!array_key_exists($accion, $mapa)) {
            Http::json(false, 'Acción no reconocida.', [], 400);
        }
        $permisos = (array) $mapa[$accion];
        if ($permisos !== [] && !Autorizacion::puedeAlguno($permisos)) {
            Auditoria::registrarSeguro('acceso.denegado', 'endpoint', $contexto, "$accion requiere " . implode('|', $permisos));
            Http::json(false, 'No tiene permisos para realizar esta acción.', [], 403);
        }
        return $accion;
    }
}
