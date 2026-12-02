<?php
/*
 * Endpoint del CRUD de documentos (crear, actualizar, suspender, reactivar) con subida real del PDF.
 * V2: permisos separados para documentos COMUNES (documentos.documento.gestionar) y
 * CONFIDENCIALES (documentos.confidencial.gestionar), CSRF y auditoría.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/DocumentoModelo.php';
require_once __DIR__ . '/../../Servicios Comunes/Seguridad/AccesoPublico.php';

const CARPETA_UPLOADS = __DIR__ . '/../uploads/documentos/';
const TAMANIO_MAXIMO_BYTES = 10 * 1024 * 1024; // 10 MB

$auth = new AuthController();
$gestion = ['documentos.documento.gestionar', 'documentos.confidencial.gestionar'];
$accion = $auth->iniciarEndpoint(['crear' => $gestion, 'actualizar' => $gestion, 'suspender' => $gestion, 'reactivar' => $gestion], 'documentos');

/** Valida y guarda el PDF (tipo MIME real, tamaño, nombre generado por el servidor). */
function procesarArchivoSubido(array $archivo): string
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new ReglaDeNegocioException('Debe seleccionar un archivo PDF.');
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        throw new ReglaDeNegocioException('Ocurrió un error al subir el archivo.');
    }
    if ($archivo['size'] > TAMANIO_MAXIMO_BYTES) {
        throw new ReglaDeNegocioException('El archivo supera el tamaño máximo permitido (10 MB).');
    }
    if ((new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']) !== 'application/pdf') {
        throw new ReglaDeNegocioException('El archivo debe ser un PDF válido.');
    }
    if (!is_dir(CARPETA_UPLOADS)) {
        mkdir(CARPETA_UPLOADS, 0750, true);
    }
    $nombre = 'doc_' . bin2hex(random_bytes(8)) . '.pdf';
    if (!move_uploaded_file($archivo['tmp_name'], CARPETA_UPLOADS . $nombre)) {
        throw new RuntimeException('No se pudo guardar el archivo en el servidor.');
    }
    return 'uploads/documentos/' . $nombre;
}

/** Exige el permiso que corresponde a la confidencialidad del documento. */
function exigirPermisoDocumento(bool $confidencial): void
{
    $permiso = $confidencial ? 'documentos.confidencial.gestionar' : 'documentos.documento.gestionar';
    if (!Autorizacion::puede($permiso)) {
        Auditoria::registrarSeguro('acceso.denegado', 'documento', null, "Requiere $permiso");
        Http::json(false, $confidencial ? 'No tiene permiso para gestionar documentos confidenciales.' : 'No tiene permiso para gestionar documentos comunes.', [], 403);
    }
}

$modelo = new DocumentoModelo();
$idDocumento = preg_match('/^[1-9]\d{0,9}$/', (string) ($_POST['id_documento'] ?? '')) ? (int) $_POST['id_documento'] : 0;
$titulo = trim((string) ($_POST['titulo'] ?? ''));
$descripcion = trim((string) ($_POST['descripcion'] ?? ''));
$idCategoria = (int) ($_POST['id_categoria'] ?? 0);
$confidencial = ($_POST['confidencial'] ?? '0') === '1';

$validarDatos = static function () use ($titulo, $descripcion, $idCategoria, $modelo): void {
    if ($titulo === '' || mb_strlen($titulo) > 200) {
        throw new ReglaDeNegocioException('El título es obligatorio (máximo 200 caracteres).');
    }
    if (mb_strlen($descripcion) > 500) {
        throw new ReglaDeNegocioException('La descripción no puede superar 500 caracteres.');
    }
    if (!in_array($idCategoria, array_map('intval', array_column($modelo->obtenerCategorias(), 'id_categoria')), true)) {
        throw new ReglaDeNegocioException('Seleccione una categoría válida.');
    }
};

switch ($accion) {
    case 'crear':
        exigirPermisoDocumento($confidencial);
        $validarDatos();
        // 1) Se valida y guarda el PDF. 2) Solo si quedó guardado, se registra con su token QR (misma fila)
        //    y la auditoría, en una transacción. Si algo falla, se revierte y se borra el archivo guardado.
        $ruta = procesarArchivoSubido($_FILES['archivo'] ?? ['error' => UPLOAD_ERR_NO_FILE]);
        $pdo = Conexion::obtenerConexion();
        $pdo->beginTransaction();
        try {
            $nuevo = $modelo->crear([
                'titulo' => $titulo, 'descripcion' => $descripcion !== '' ? $descripcion : null, 'archivo_url' => $ruta,
                'id_categoria' => $idCategoria, 'id_usuario_carga' => $auth->idUsuario(), 'confidencial' => $confidencial,
            ]);
            Auditoria::registrar('documento.crear', 'documento', $nuevo['id'], null, ['titulo' => $titulo, 'confidencial' => $confidencial, 'id_categoria' => $idCategoria, 'qr' => 'generado']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            @unlink(__DIR__ . '/../' . $ruta);
            throw $e;
        }
        Http::json(true, 'Documento cargado correctamente. Su código QR quedó generado.', [
            'id_documento' => $nuevo['id'],
            'url_qr' => $confidencial ? null : AccesoPublico::urlDocumento($nuevo['token_qr']),
        ]);

    case 'actualizar':
        $actual = $modelo->buscarPorId($idDocumento);
        if ($actual === false) {
            Http::json(false, 'El documento no existe.', [], 404);
        }
        exigirPermisoDocumento((bool) $actual['confidencial']);
        exigirPermisoDocumento($confidencial);
        $validarDatos();
        $ruta = $actual['archivo_url'];
        $archivo = $_FILES['archivo'] ?? ['error' => UPLOAD_ERR_NO_FILE];
        if ($archivo['error'] !== UPLOAD_ERR_NO_FILE) {
            // El PDF anterior se CONSERVA en disco (trazabilidad): solo cambia la referencia.
            $ruta = procesarArchivoSubido($archivo);
        }
        $modelo->actualizar($idDocumento, ['titulo' => $titulo, 'descripcion' => $descripcion !== '' ? $descripcion : null, 'archivo_url' => $ruta, 'id_categoria' => $idCategoria, 'confidencial' => $confidencial]);
        Auditoria::registrar('documento.editar', 'documento', $idDocumento,
            ['titulo' => $actual['titulo'], 'confidencial' => (bool) $actual['confidencial'], 'archivo' => basename($actual['archivo_url'])],
            ['titulo' => $titulo, 'confidencial' => $confidencial, 'archivo' => basename($ruta)]);
        Http::json(true, 'Documento actualizado correctamente.');

    case 'suspender':
    case 'reactivar':
        $actual = $modelo->buscarPorId($idDocumento);
        if ($actual === false) {
            Http::json(false, 'El documento no existe.', [], 404);
        }
        exigirPermisoDocumento((bool) $actual['confidencial']);
        $accion === 'suspender' ? $modelo->suspender($idDocumento) : $modelo->reactivar($idDocumento);
        Auditoria::registrar('documento.' . $accion, 'documento', $idDocumento, ['activo' => (bool) $actual['activo']], ['activo' => $accion === 'reactivar']);
        Http::json(true, $accion === 'suspender' ? 'Documento suspendido correctamente.' : 'Documento reactivado correctamente.');
}
