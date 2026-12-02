<?php
/*
 * Endpoint de SOLICITUDES de traslado (JSON, POST, CSRF).
 * Cada acción declara el permiso que exige; además se verifica el ALCANCE sobre la fila.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/SolicitudModelo.php';

date_default_timezone_set('America/Montevideo');

$auth = new AuthController();
$accion = $auth->iniciarEndpoint([
    'crear' => 'traslados.solicitud.crear',
    'consultar-fecha' => 'traslados.solicitud.crear',
    'aprobar' => 'traslados.solicitud.aprobar',
    'rechazar' => 'traslados.solicitud.aprobar',
    // 2.0.6: quien puede resolver una solicitud puede corregir sus datos operativos antes de aprobarla
    'modificar' => 'traslados.solicitud.aprobar',
    'cancelar' => 'traslados.solicitud.cancelar',
], 'solicitudes');

$modelo = new SolicitudModelo();
$yo = $auth->idUsuario();

function entero(mixed $v): int
{
    $v = trim((string) $v);
    return preg_match('/^[1-9]\d{0,9}$/', $v) ? (int) $v : 0;
}

function fechaHora(string $campo): ?DateTimeImmutable
{
    $texto = (string) ($_POST[$campo] ?? '');
    $f = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $texto);
    $err = DateTimeImmutable::getLastErrors();
    return ($f === false || ($err && ($err['warning_count'] || $err['error_count']))) ? null : $f;
}

/** Carga la solicitud y verifica que esté dentro del alcance del permiso indicado. */
function solicitudEnAlcance(SolicitudModelo $modelo, string $permiso): array
{
    $id = entero($_POST['id_solicitud'] ?? '');
    $s = $id > 0 ? $modelo->buscar($id) : false;
    if ($s === false || !Autorizacion::dentroDeAlcance($permiso, (int) $s['id_usuario_solicita'], $s['id_area_solicitante'] === null ? null : (int) $s['id_area_solicitante'])) {
        Http::json(false, 'La solicitud no existe o no está dentro de su alcance.', [], 404);
    }
    return $s;
}

function ubicacionDesdePost(string $prefijo): array
{
    return [
        'modo' => ($_POST[$prefijo . '_modo'] ?? 'institucional') === 'direccion' ? 'direccion' : 'institucional',
        'id' => entero($_POST['id_' . $prefijo] ?? ''),
        'calle' => (string) ($_POST[$prefijo . '_calle'] ?? ''),
        'numero' => (string) ($_POST[$prefijo . '_numero'] ?? ''),
        'esquina' => (string) ($_POST[$prefijo . '_esquina'] ?? ''),
        'localidad' => (string) ($_POST[$prefijo . '_localidad'] ?? ''),
        'referencia' => (string) ($_POST[$prefijo . '_referencia'] ?? ''),
    ];
}

switch ($accion) {
    case 'consultar-fecha':
        $f = fechaHora('fecha_hora');
        if ($f === null) {
            Http::json(true, '', ['fecha_especial' => null]);
        }
        $esp = $modelo->fechaEspecial($f);
        Http::json(true, '', ['fecha_especial' => $esp ? ['nombre' => $esp['nombre'], 'nivel' => $esp['nivel_alerta'], 'anticipacion_dias' => (int) $esp['anticipacion_dias']] : null]);

    case 'crear':
        $resultado = $modelo->crear([
            'id_tipo_traslado' => entero($_POST['id_tipo_traslado'] ?? ''),
            'ci_paciente' => preg_replace('/\D/', '', (string) ($_POST['ci_paciente'] ?? '')),
            'nombre_paciente' => trim(preg_replace('/\s+/', ' ', (string) ($_POST['nombre_paciente'] ?? ''))),
            'apellido_paciente' => trim(preg_replace('/\s+/', ' ', (string) ($_POST['apellido_paciente'] ?? ''))),
            'id_tipo_elemento' => entero($_POST['id_tipo_elemento'] ?? ''),
            'detalle_carga' => (string) ($_POST['detalle_carga'] ?? ''),
            'contiene_confidencial' => ($_POST['contiene_confidencial'] ?? '') === '1',
            'conf_descripcion' => (string) ($_POST['conf_descripcion'] ?? ''),
            'conf_bultos' => entero($_POST['conf_bultos'] ?? ''),
            'conf_precinto' => (string) ($_POST['conf_precinto'] ?? ''),
            'conf_destinatario' => (string) ($_POST['conf_destinatario'] ?? ''),
            'conf_cargo' => (string) ($_POST['conf_cargo'] ?? ''),
            'id_prioridad' => entero($_POST['id_prioridad'] ?? ''),
            'fecha_hora' => fechaHora('fecha_hora'),
            'con_retorno' => ($_POST['con_retorno'] ?? '') === '1',
            'observaciones' => (string) ($_POST['observaciones'] ?? ''),
            'origen' => ubicacionDesdePost('origen'),
            'destino' => ubicacionDesdePost('destino'),
        ], $yo, isset($_SESSION['id_area']) ? (int) $_SESSION['id_area'] : null);
        Http::json(true, 'Solicitud ' . $resultado['codigo'] . ' registrada. Quedó pendiente de aprobación.', $resultado);

    case 'aprobar':
        $s = solicitudEnAlcance($modelo, 'traslados.solicitud.aprobar');
        $idTraslado = $modelo->aprobar((int) $s['id_solicitud'], $yo, (string) ($_POST['observacion'] ?? ''));
        Http::json(true, 'Solicitud aprobada. Se generó el traslado ' . sprintf('TR-%05d', $idTraslado) . ' (por asignar).', ['id_traslado' => $idTraslado]);

    case 'modificar':
        $s = solicitudEnAlcance($modelo, 'traslados.solicitud.aprobar');
        $r = $modelo->modificarPendiente((int) $s['id_solicitud'], [
            'id_prioridad' => entero($_POST['id_prioridad'] ?? ''),
            'fecha_hora' => fechaHora('fecha_hora'),
            'con_retorno' => ($_POST['con_retorno'] ?? '') === '1',
            'id_tipo_elemento' => entero($_POST['id_tipo_elemento'] ?? ''),
            'detalle_carga' => (string) ($_POST['detalle_carga'] ?? ''),
            'observaciones' => (string) ($_POST['observaciones'] ?? ''),
            'origen' => ($_POST['origen_modo'] ?? 'actual') === 'actual' ? ['modo' => 'actual'] : ubicacionDesdePost('origen'),
            'destino' => ($_POST['destino_modo'] ?? 'actual') === 'actual' ? ['modo' => 'actual'] : ubicacionDesdePost('destino'),
            'motivo' => (string) ($_POST['motivo'] ?? ''),
        ], $yo);
        Http::json(true, 'Cambios guardados (' . $r['descripcion'] . '). La solicitud sigue pendiente de aprobación.', $r);

    case 'rechazar':
        $s = solicitudEnAlcance($modelo, 'traslados.solicitud.aprobar');
        $modelo->rechazar((int) $s['id_solicitud'], $yo, (string) ($_POST['observacion'] ?? ''));
        Http::json(true, 'Solicitud rechazada. El solicitante verá el motivo.');

    case 'cancelar':
        $s = solicitudEnAlcance($modelo, 'traslados.solicitud.cancelar');
        $modelo->cancelar((int) $s['id_solicitud'], $yo, (string) ($_POST['motivo'] ?? ''));
        Http::json(true, 'Solicitud cancelada.');
}
