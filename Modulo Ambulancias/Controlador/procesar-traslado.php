<?php
/*
 * Endpoint de la operación de TRASLADOS (JSON, POST, CSRF): asignación, ejecución y cancelación.
 * V1 permitía todas estas acciones a cualquier usuario con sesión; ahora cada una exige su permiso
 * y se verifica el alcance sobre el traslado concreto.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/TrasladoModelo.php';

date_default_timezone_set('America/Montevideo');

$auth = new AuthController();
$accion = $auth->iniciarEndpoint([
    'disponibilidad' => 'traslados.planificacion.gestionar',
    'asignar' => 'traslados.planificacion.gestionar',
    'desasignar' => 'traslados.planificacion.gestionar',
    'cancelar' => 'traslados.planificacion.gestionar',
    'iniciar' => ['traslados.ejecucion.operar', 'traslados.planificacion.gestionar'],
    'finalizar' => ['traslados.ejecucion.operar', 'traslados.planificacion.gestionar'],
], 'traslados');

$modelo = new TrasladoModelo();
$yo = $auth->idUsuario();

function entero(mixed $v): int
{
    $v = trim((string) $v);
    return preg_match('/^[1-9]\d{0,9}$/', $v) ? (int) $v : 0;
}

function fechaHora(string $campo): ?DateTimeImmutable
{
    $f = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string) ($_POST[$campo] ?? ''));
    $err = DateTimeImmutable::getLastErrors();
    return ($f === false || ($err && ($err['warning_count'] || $err['error_count']))) ? null : $f;
}

/** Verifica que el traslado esté dentro del alcance: planificación (solicitante/área) o personal asignado. */
function trasladoEnAlcance(TrasladoModelo $modelo, int $yo, bool $operacion): array
{
    $id = entero($_POST['id_traslado'] ?? '');
    $t = $id > 0 ? $modelo->datosAlcance($id) : false;
    $ok = false;
    if ($t !== false) {
        $ok = Autorizacion::dentroDeAlcance('traslados.planificacion.gestionar', (int) $t['id_usuario_solicita'], $t['id_area_solicitante'] === null ? null : (int) $t['id_area_solicitante']);
        if (!$ok && $operacion && Autorizacion::puede('traslados.ejecucion.operar')) {
            $ok = Autorizacion::alcance('traslados.ejecucion.operar') === Autorizacion::GLOBAL
                || (int) $t['id_chofer'] === $yo || (int) $t['id_enfermero'] === $yo;
        }
    }
    if (!$ok) {
        Http::json(false, 'El traslado no existe o no está dentro de su alcance.', [], 404);
    }
    return $t;
}

/** El personal con alcance "propio" solo opera lo que tiene asignado; el gestor de planificación, todo su alcance. */
$soloPropio = !Autorizacion::puede('traslados.planificacion.gestionar') && Autorizacion::alcance('traslados.ejecucion.operar') !== Autorizacion::GLOBAL;

switch ($accion) {
    case 'disponibilidad':
        $t = trasladoEnAlcance($modelo, $yo, false);
        $ini = fechaHora('inicio');
        $fin = fechaHora('fin');
        if ($ini === null || $fin === null || $fin <= $ini) {
            Http::json(false, 'Indique una franja válida.');
        }
        $flota = new FlotaModelo();
        $idElemento = entero($_POST['id_tipo_elemento'] ?? '');
        Http::json(true, '', ['vehiculos' => $flota->disponiblesEn($ini->format('Y-m-d H:i:s'), $fin->format('Y-m-d H:i:s'), $idElemento ?: null, (int) $t['id_traslado'])]);

    case 'asignar':
        $t = trasladoEnAlcance($modelo, $yo, false);
        $ini = fechaHora('inicio');
        $fin = fechaHora('fin');
        if ($ini === null || $fin === null) {
            Http::json(false, 'Indique la franja horaria (inicio y fin estimado).');
        }
        $idVehiculo = entero($_POST['id_vehiculo'] ?? '');
        $idChofer = entero($_POST['id_chofer'] ?? '');
        $idAcomp = entero($_POST['id_acompanante'] ?? '');
        if ($idVehiculo === 0 || $idChofer === 0) {
            Http::json(false, 'Seleccione la unidad y el chofer.');
        }
        $obs = trim((string) ($_POST['observacion'] ?? ''));
        $modelo->asignar((int) $t['id_traslado'], $idVehiculo, $idChofer, $idAcomp ?: null, $ini, $fin, $yo, $obs !== '' ? mb_substr($obs, 0, 500) : null);
        Http::json(true, 'Unidad y personal asignados. La unidad quedó reservada para esa franja.');

    case 'desasignar':
        $t = trasladoEnAlcance($modelo, $yo, false);
        $modelo->desasignar((int) $t['id_traslado'], $yo, (string) ($_POST['motivo'] ?? ''));
        Http::json(true, 'Asignación liberada. El traslado volvió a «Por asignar».');

    case 'cancelar':
        $t = trasladoEnAlcance($modelo, $yo, false);
        $modelo->cancelar((int) $t['id_traslado'], $yo, (string) ($_POST['motivo'] ?? ''));
        Http::json(true, 'Traslado cancelado y unidad liberada.');

    case 'iniciar':
        $t = trasladoEnAlcance($modelo, $yo, true);
        $modelo->iniciar((int) $t['id_traslado'], $yo, $soloPropio);
        Http::json(true, 'Traslado iniciado.');

    case 'finalizar':
        $t = trasladoEnAlcance($modelo, $yo, true);
        $modelo->finalizar((int) $t['id_traslado'], $yo, $soloPropio, [
            'recibido_por_nombre' => (string) ($_POST['recibido_por_nombre'] ?? ''),
            'recibido_por_documento' => (string) ($_POST['recibido_por_documento'] ?? ''),
            'recibido_por_cargo' => (string) ($_POST['recibido_por_cargo'] ?? ''),
            'conforme' => ($_POST['conforme'] ?? '1') === '1',
            'observacion' => (string) ($_POST['observacion'] ?? ''),
        ] + (isset($_POST['precinto_intacto']) && $_POST['precinto_intacto'] !== '' ? ['precinto_intacto' => $_POST['precinto_intacto'] === '1'] : []));
        Http::json(true, 'Traslado finalizado. La entrega quedó registrada.');
}
