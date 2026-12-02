<?php
/* Endpoint de FLOTA (JSON, POST, CSRF). */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/FlotaModelo.php';

date_default_timezone_set('America/Montevideo');

$auth = new AuthController();
$accion = $auth->iniciarEndpoint([
    'historial' => 'flota.vehiculo.ver',
    'crear' => 'flota.vehiculo.gestionar',
    'actualizar' => 'flota.vehiculo.gestionar',
    'estado' => 'flota.vehiculo.gestionar',
    'indisponibilidad' => 'flota.disponibilidad.gestionar',
    'anular-indisponibilidad' => 'flota.disponibilidad.gestionar',
], 'flota');

$modelo = new FlotaModelo();
$yo = $auth->idUsuario();
$entero = static fn (mixed $v): int => preg_match('/^[1-9]\d{0,9}$/', trim((string) $v)) ? (int) $v : 0;
$fecha = static function (string $campo): ?DateTimeImmutable {
    $f = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string) ($_POST[$campo] ?? ''));
    $e = DateTimeImmutable::getLastErrors();
    return ($f === false || ($e && ($e['warning_count'] || $e['error_count']))) ? null : $f;
};
$datos = static fn (): array => [
    'matricula' => (string) ($_POST['matricula'] ?? ''),
    'identificador_interno' => (string) ($_POST['identificador_interno'] ?? ''),
    'id_tipo_vehiculo' => (int) ($_POST['id_tipo_vehiculo'] ?? 0),
    'observaciones' => (string) ($_POST['observaciones'] ?? ''),
];

switch ($accion) {
    case 'historial':
        $id = $entero($_POST['id_vehiculo'] ?? '');
        if ($modelo->buscar($id) === false) {
            Http::json(false, 'La unidad no existe.', [], 404);
        }
        Http::json(true, '', ['historial' => array_map(static fn ($h) => [
            'fecha' => date('d/m/Y H:i', strtotime($h['fecha_hora'])), 'campo' => $h['campo'], 'antes' => $h['valor_anterior'],
            'despues' => $h['valor_nuevo'], 'obs' => $h['observacion'], 'usuario' => $h['usuario'],
        ], $modelo->historialDe($id)), 'indisponibilidades' => array_map(static fn ($i) => [
            'id' => (int) $i['id_indisponibilidad'], 'inicio' => date('d/m/Y H:i', strtotime($i['inicio'])), 'fin' => date('d/m/Y H:i', strtotime($i['fin'])),
            'motivo' => FlotaModelo::MOTIVOS_INDISP[$i['motivo']] ?? $i['motivo'], 'obs' => $i['observacion'], 'por' => $i['registrado_por_nombre'],
        ], $modelo->indisponibilidadesVigentes($id))]);

    case 'crear':
        $id = $modelo->crear($datos(), $yo);
        Http::json(true, 'Unidad registrada.', ['id_vehiculo' => $id]);

    case 'actualizar':
        $id = $entero($_POST['id_vehiculo'] ?? '');
        $modelo->actualizar($id, $datos(), ($_POST['activo'] ?? '1') === '1', $yo);
        Http::json(true, 'Unidad actualizada.');

    case 'estado':
        $id = $entero($_POST['id_vehiculo'] ?? '');
        $limpieza = (string) ($_POST['estado_limpieza'] ?? '');
        $modelo->cambiarEstado($id, $entero($_POST['id_estado_operativo'] ?? ''), $limpieza !== '' ? $limpieza : null, (string) ($_POST['observacion'] ?? ''), $yo);
        Http::json(true, 'Estado actualizado.');

    case 'indisponibilidad':
        $ini = $fecha('inicio');
        $fin = $fecha('fin');
        if ($ini === null || $fin === null) {
            Http::json(false, 'Indique inicio y fin de la franja.');
        }
        $obs = trim((string) ($_POST['observacion'] ?? ''));
        $modelo->registrarIndisponibilidad($entero($_POST['id_vehiculo'] ?? ''), $ini, $fin, (string) ($_POST['motivo'] ?? ''), $obs !== '' ? mb_substr($obs, 0, 255) : null, $yo);
        Http::json(true, 'Franja de indisponibilidad registrada.');

    case 'anular-indisponibilidad':
        $modelo->anularIndisponibilidad($entero($_POST['id_indisponibilidad'] ?? ''), $yo);
        Http::json(true, 'Franja anulada.');
}
