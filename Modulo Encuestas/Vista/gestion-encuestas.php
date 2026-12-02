<?php
/*
 * Encuestas: habilitación de la encuesta por documento (administrador de encuestas)
 * y lectura/moderación de comentarios. Los comentarios ocultos dejan de mostrarse en
 * las estadísticas pero no se borran (trazabilidad).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/EncuestaModelo.php';

$auth = new AuthController();
$auth->protegerVista(['encuestas.encuesta.administrar', 'encuestas.comentarios.ver']);
$paginaActual = 'encuestas';
$tituloPagina = 'Encuestas';

$modelo = new EncuestaModelo();
$administra = Autorizacion::puede('encuestas.encuesta.administrar');
$verComentarios = Autorizacion::puede('encuestas.comentarios.ver');
$documentos = $modelo->documentosConEncuesta();
$periodo = EncuestaModelo::periodo(['tipo' => 'rango', 'desde' => date('Y-m-d', strtotime('-12 months')), 'hasta' => date('Y-m-d')]);
// Filtros de comentarios (se conservan al paginar): documento y, para quien modera, incluir ocultos
$idDocFiltro = (int) ($_GET['documento'] ?? 0);
$idDocFiltro = in_array($idDocFiltro, array_map('intval', array_column($documentos, 'id_documento')), true) ? $idDocFiltro : 0;
$verOcultos = $administra && ($_GET['ocultos'] ?? '') === '1';
$filtroComentarios = ['desde' => $periodo['desde'], 'hasta' => $periodo['hasta'], 'id_documento' => $idDocFiltro];
$comentarios = [];
$paginacion = null;
if ($verComentarios) {
    // Paginación en SQL: COUNT + LIMIT 10 OFFSET n (nunca se cargan todos los comentarios)
    $paginacion = Paginacion::desdeUrl($modelo->contarComentarios($filtroComentarios, $verOcultos), 10);
    $comentarios = $modelo->comentariosPagina($filtroComentarios, $verOcultos, $paginacion->porPagina, $paginacion->offset);
}

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Encuestas</h1>
        <p class="page-subtitle">Encuesta de satisfacción por documento (anónima). Gestione en qué documentos se ofrece y revise los comentarios.</p>
    </div>
    <?php if (Autorizacion::puede('encuestas.estadisticas.ver')): ?><div class="acciones-cabecera"><a class="btn btn-primary" href="resultados-encuestas.php"><span class="material-symbols-outlined">analytics</span> Estadísticas</a></div><?php endif; ?>
</div>
<div class="alerta alerta-info"><span class="material-symbols-outlined">info</span><span>Formato vigente: facilidad de acceso (1 a 5), utilidad de la información y comentario opcional. La incorporación de un formato definido por el Hospital queda pendiente de validación.</span></div>

<section class="table-section" style="margin-bottom:24px">
    <div class="table-toolbar"><h2 class="table-title">Encuesta por documento</h2></div>
    <div class="table-responsive"><table class="data-table">
        <thead><tr><th>Documento</th><th>Categoría</th><th>Respuestas</th><th>Última respuesta</th><th>Encuesta</th></tr></thead>
        <tbody>
        <?php foreach ($documentos as $d): ?>
            <tr class="<?= $d['activo'] ? '' : 'row-completed' ?>">
                <td class="td-title"><?= esc($d['titulo']) ?><?= $d['activo'] ? '' : ' <span class="badge badge-gray">Documento suspendido</span>' ?></td>
                <td><?= esc($d['nombre_categoria']) ?></td>
                <td><?= (int) $d['respuestas'] ?></td>
                <td><?= $d['ultima'] ? esc(date('m/Y', strtotime($d['ultima']))) : '—' ?></td>
                <td>
                    <?php if ($administra): ?>
                        <label class="casilla"><input type="checkbox" data-habilitar="<?= (int) $d['id_documento'] ?>"<?= $d['encuesta_habilitada'] ? ' checked' : '' ?>> <?= $d['encuesta_habilitada'] ? 'Habilitada' : 'Deshabilitada' ?></label>
                    <?php else: ?>
                        <?= $d['encuesta_habilitada'] ? '<span class="badge badge-success">Habilitada</span>' : '<span class="badge badge-gray">Deshabilitada</span>' ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
</section>

<?php if ($verComentarios): ?>
<section class="table-section" id="comentarios">
    <div class="table-toolbar"><h2 class="table-title">Comentarios de los últimos 12 meses</h2></div>
    <form class="filtros-linea" method="get" action="#comentarios" id="filtrosComentarios" data-filtro-vivo="listaComentarios">
        <div class="form-group ancho"><label class="form-label" for="cDoc">Documento</label>
            <select class="form-control" id="cDoc" name="documento"><option value="">Todos</option>
                <?php foreach ($documentos as $d): ?><option value="<?= (int) $d['id_documento'] ?>"<?= $idDocFiltro === (int) $d['id_documento'] ? ' selected' : '' ?>><?= esc($d['titulo']) ?></option><?php endforeach; ?></select></div>
        <?php if ($administra): ?><div class="form-group"><label class="casilla"><input type="checkbox" name="ocultos" value="1"<?= $verOcultos ? ' checked' : '' ?>> Incluir comentarios ocultos</label></div><?php endif; ?>
        <div class="form-group acciones-filtro"><button class="btn btn-primary solo-sin-js" type="submit">Filtrar</button><a class="btn btn-outline-sm" href="gestion-encuestas.php#comentarios" data-limpiar-filtros="filtrosComentarios">Limpiar filtros</a></div>
    </form>
    <p class="texto-pequeno" style="padding:10px 24px 0">Por anonimato se muestra solo el mes y año. Orden: del más reciente al más antiguo.<?= $administra ? ' Ocultar un comentario lo retira de las estadísticas; no se borra.' : '' ?></p>
    <div id="listaComentarios" class="lista-comentarios">
    <div style="padding:0 24px">
    <?php foreach ($comentarios as $c): ?>
        <div class="comentario-item<?= $c['comentario_oculto'] ? ' oculto' : '' ?>">
            <div class="comentario-cuerpo"><p><?= nl2br(esc($c['comentario'])) ?></p>
                <p class="texto-pequeno"><?= esc($c['titulo']) ?> · Facilidad <?= (int) $c['calificacion_acceso'] ?>/5 · <?= esc($c['periodo']) ?><?= $c['comentario_oculto'] ? ' · OCULTO' : '' ?></p></div>
            <?php if ($administra): ?><button class="btn btn-outline-sm" type="button" data-moderar="<?= (int) $c['id_encuesta'] ?>" data-ocultar="<?= $c['comentario_oculto'] ? '0' : '1' ?>"><?= $c['comentario_oculto'] ? 'Mostrar' : 'Ocultar' ?></button><?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php if ($comentarios === []): ?><p class="tabla-vacia">Sin comentarios para los filtros elegidos.</p><?php endif; ?>
    </div>
    <?= $paginacion->html('comentarios', ['documento' => $idDocFiltro, 'ocultos' => $verOcultos ? '1' : '']) ?>
    </div>
</section>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const URL = '../Controlador/procesar-gestion-encuestas.php';
    document.querySelectorAll('[data-habilitar]').forEach(function (c) {
        c.addEventListener('change', async function () {
            const r = await SIGSM.post(URL, { accion: 'habilitar', id_documento: c.dataset.habilitar, habilitada: c.checked ? '1' : '0' });
            SIGSM.aviso(r.mensaje, r.exito ? 'exito' : 'error');
            if (r.exito) { setTimeout(function () { location.reload(); }, 600); } else { c.checked = !c.checked; }
        });
    });
    // Delegado: la lista de comentarios se reemplaza al filtrar o paginar (sin recargar ni mover la pantalla)
    document.addEventListener('click', async function (e) {
        const b = e.target.closest('[data-moderar]');
        if (!b) { return; }
        b.disabled = true;
        const r = await SIGSM.post(URL, { accion: 'moderar', id_encuesta: b.dataset.moderar, ocultar: b.dataset.ocultar });
        SIGSM.aviso(r.mensaje, r.exito ? 'exito' : 'error');
        b.disabled = false;
        if (r.exito) { SIGSM.recargarFiltros(document.getElementById('filtrosComentarios')); }
    });
});
</script>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
