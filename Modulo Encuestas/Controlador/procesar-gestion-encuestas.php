<?php
/* Administración de encuestas: habilitar por documento y moderar comentarios (JSON, POST, CSRF). */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/EncuestaModelo.php';
require_once __DIR__ . '/../../Modulo Documentacion/Modelo/DocumentoModelo.php';

$auth = new AuthController();
$accion = $auth->iniciarEndpoint(['habilitar' => 'encuestas.encuesta.administrar', 'moderar' => 'encuestas.encuesta.administrar'], 'encuestas');
$entero = static fn (mixed $v): int => preg_match('/^[1-9]\d{0,9}$/', trim((string) $v)) ? (int) $v : 0;

switch ($accion) {
    case 'habilitar':
        $id = $entero($_POST['id_documento'] ?? '');
        $doc = (new DocumentoModelo())->buscarPorId($id);
        if ($doc === false || $doc['confidencial']) {
            Http::json(false, 'Documento no válido.', [], 404);
        }
        $hab = ($_POST['habilitada'] ?? '') === '1';
        (new DocumentoModelo())->cambiarEncuestaHabilitada($id, $hab);
        Auditoria::registrar('encuesta.habilitar', 'documento', $id, ['encuesta_habilitada' => (bool) $doc['encuesta_habilitada']], ['encuesta_habilitada' => $hab]);
        Http::json(true, $hab ? 'Encuesta habilitada para el documento.' : 'Encuesta deshabilitada para el documento.');

    case 'moderar':
        $id = $entero($_POST['id_encuesta'] ?? '');
        $ocultar = ($_POST['ocultar'] ?? '') === '1';
        if (!(new EncuestaModelo())->moderarComentario($id, $ocultar)) {
            Http::json(false, 'El comentario no existe o ya estaba en ese estado.');
        }
        Auditoria::registrar('encuesta.comentario.' . ($ocultar ? 'ocultar' : 'mostrar'), 'encuesta_documento', $id);
        Http::json(true, $ocultar ? 'Comentario ocultado.' : 'Comentario visible nuevamente.');
}
