<?php
/*
 * Documentación confidencial: solo usuarios con documentos.confidencial.ver o .gestionar.
 * Cada visualización o descarga queda registrada en la auditoría (servir-documento.php).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/DocumentoModelo.php';

$auth = new AuthController();
$auth->protegerVista(['documentos.confidencial.ver', 'documentos.confidencial.gestionar']);
$paginaActual = 'confidencial';
$tituloPagina = 'Documentación confidencial';
$gestiona = Autorizacion::puede('documentos.confidencial.gestionar');
$documentos = (new DocumentoModelo())->listarConfidenciales($gestiona);
$pdo = Conexion::obtenerConexion();
$accesos = $pdo->query(
    "SELECT a.fecha_hora, a.accion, a.id_entidad, CONCAT(u.nombre, ' ', u.apellido) AS usuario
       FROM auditoria a LEFT JOIN usuario u ON u.id_usuario = a.id_usuario
      WHERE a.accion LIKE 'documento.confidencial.%' ORDER BY a.id_auditoria DESC LIMIT 15"
)->fetchAll();

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Documentación confidencial</h1>
        <p class="page-subtitle">Estos documentos no se publican en el código QR ni en el panel general. Cada consulta o descarga queda registrada.</p>
    </div>
    <?php if ($gestiona): ?><div class="acciones-cabecera"><a class="btn btn-primary" href="cargar-documento.php"><span class="material-symbols-outlined">upload_file</span> Cargar documento</a></div><?php endif; ?>
</div>
<div class="alerta alerta-aviso"><span class="material-symbols-outlined">policy</span><span>Al abrir o descargar un documento, su usuario, la fecha y la hora quedan registrados en la auditoría.</span></div>
<section class="table-section" style="margin-bottom:24px">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Título</th><th>Categoría</th><th>Cargado</th><th>Estado</th><th class="text-right">Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($documentos as $d): $url = '../Controlador/servir-documento.php?id=' . (int) $d['id_documento']; ?>
                <tr>
                    <td class="td-title"><span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle">lock</span> <?= esc($d['titulo']) ?><p class="td-subtitle"><?= esc($d['descripcion'] ?? '') ?></p></td>
                    <td><?= esc($d['nombre_categoria']) ?></td>
                    <td><?= esc(date('d/m/Y', strtotime($d['fecha_carga']))) ?><p class="td-subtitle"><?= esc($d['cargado_por']) ?></p></td>
                    <td><?= $d['activo'] ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-gray">Suspendido</span>' ?></td>
                    <td class="text-right acciones-fila">
                        <a class="btn btn-outline-sm" href="<?= esc($url . '&accion=ver') ?>" target="_blank" rel="noopener">Ver</a>
                        <a class="btn btn-outline-sm" href="<?= esc($url . '&accion=descargar') ?>">Descargar</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($documentos === []): ?><tr><td class="tabla-vacia" colspan="5"><span class="material-symbols-outlined">lock</span><p>No hay documentos confidenciales.</p></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<section class="card">
    <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">history</span></div><h2 class="card-title">Últimos accesos registrados</h2></div>
    <?php if ($accesos === []): ?><p class="texto-pequeno">Todavía no hay accesos registrados.</p><?php endif; ?>
    <?php foreach ($accesos as $a): ?>
        <p class="texto-pequeno"><?= esc(date('d/m/Y H:i:s', strtotime($a['fecha_hora']))) ?> · <?= esc($a['usuario'] ?? '—') ?> · <?= $a['accion'] === 'documento.confidencial.descargar' ? 'descargó' : 'consultó' ?> el documento #<?= esc($a['id_entidad']) ?></p>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
