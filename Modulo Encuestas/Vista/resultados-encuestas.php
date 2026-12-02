<?php
/*
 * Estadísticas de encuestas con filtros temporales (año, mes, semana ISO o período),
 * por categoría y documento. Anonimato: los promedios y desgloses con menos de N respuestas
 * (configurable, encuestas.umbral_minimo) no se muestran; los comentarios exigen un permiso aparte.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/EncuestaModelo.php';

$auth = new AuthController();
$auth->protegerVista('encuestas.estadisticas.ver');
$paginaActual = 'encuestas-resultados';
$tituloPagina = 'Estadísticas de encuestas';

$modelo = new EncuestaModelo();
$k = max(1, Parametros::entero('encuestas.umbral_minimo'));
$periodo = EncuestaModelo::periodo($_GET);
$categorias = $modelo->categoriasConRespuestas();
$documentos = $modelo->documentosConEncuesta();
$idCat = (int) ($_GET['categoria'] ?? 0);
$idDoc = (int) ($_GET['documento'] ?? 0);
$idCat = in_array($idCat, array_map('intval', array_column($categorias, 'id_categoria')), true) ? $idCat : 0;
$idDoc = in_array($idDoc, array_map('intval', array_column($documentos, 'id_documento')), true) ? $idDoc : 0;
$f = ['desde' => $periodo['desde'], 'hasta' => $periodo['hasta'], 'id_categoria' => $idCat, 'id_documento' => $idDoc];

$resumen = $modelo->resumen($f);
$duracion = $periodo['desde']->diff($periodo['hasta']);
$anterior = $modelo->resumen(['desde' => $periodo['desde']->sub($duracion), 'hasta' => $periodo['desde']] + $f);
$serie = $modelo->serie($f);
$suficiente = $resumen['total'] >= $k;
$distCal = $suficiente ? $modelo->distribucionCalificacion($f) : [];
$distUtil = $suficiente ? $modelo->distribucionUtilidad($f) : [];
$porCategoria = $modelo->desglose($f, 'categoria');
$porDocumento = $modelo->desglose($f, 'documento');
$verComentarios = Autorizacion::puede('encuestas.comentarios.ver');
$comentarios = $verComentarios ? $modelo->comentarios($f, 10, false) : [];

$pct = static fn (int $a, int $t): int => $t > 0 ? (int) round($a * 100 / $t) : 0;
$dec = static fn (?float $v): string => $v === null ? '–' : number_format($v, 1, ',', '.');
$variacion = static function (int $actual, int $previo): string {
    if ($previo === 0) {
        return $actual > 0 ? 'sin datos en el período anterior' : '';
    }
    $v = (int) round(($actual - $previo) * 100 / $previo);
    return ($v >= 0 ? '+' : '') . $v . ' % respecto del período anterior';
};
$maxN = max(1, ...array_column($serie['puntos'], 'n'));

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Estadísticas de encuestas</h1>
        <p class="page-subtitle" data-filtro-subtitulo><?= esc($periodo['etiqueta']) ?> · Las respuestas son anónimas. Los desgloses con menos de <?= $k ?> respuestas no se muestran.</p>
    </div>
</div>

<section class="table-section" style="margin-bottom:24px">
    <form class="filtros-linea filtros-estadisticas" method="get" id="formPeriodo" data-filtro-vivo="resultadosEstadisticas">
        <fieldset class="form-group selector-periodo"><legend class="form-label">Período</legend>
            <div class="segmentado">
                <?php foreach (['anio' => 'Año', 'mes' => 'Mes', 'semana' => 'Semana', 'rango' => 'Personalizado'] as $v => $t): ?>
                    <label><input type="radio" name="tipo" value="<?= $v ?>"<?= $periodo['tipo'] === $v ? ' checked' : '' ?>><span><?= $t ?></span></label>
                <?php endforeach; ?>
            </div></fieldset>
        <div class="zona-fechas">
        <div class="form-group" data-periodo="anio"><label class="form-label" for="pAnio">Año</label><input class="form-control" type="number" id="pAnio" name="anio" min="<?= Fechas::inicioSistema()->format('Y') ?>" max="<?= date('Y') ?>" value="<?= esc($periodo['valores']['anio'] ?? date('Y')) ?>"></div>
        <div class="form-group" data-periodo="mes"><label class="form-label" for="pMes">Mes</label><input class="form-control" type="month" id="pMes" name="mes" min="<?= Fechas::inicioSistema()->format('Y-m') ?>" max="<?= date('Y-m') ?>" value="<?= esc($periodo['valores']['mes'] ?? date('Y-m')) ?>"></div>
        <div class="form-group" data-periodo="semana"><label class="form-label" for="pSemana">Semana</label><input class="form-control" type="week" id="pSemana" name="semana" min="<?= Fechas::inicioSistema()->format('o-\\WW') ?>" max="<?= date('o-\\WW') ?>" value="<?= esc($periodo['valores']['semana'] ?? date('o-\WW')) ?>"></div>
        <div class="form-group" data-periodo="rango"><label class="form-label" for="pDesde">Desde</label><input class="form-control" type="date" id="pDesde" name="desde" <?= Fechas::atributos() ?> value="<?= esc($periodo['valores']['desde'] ?? '') ?>"></div>
        <div class="form-group" data-periodo="rango"><label class="form-label" for="pHasta">Hasta</label><input class="form-control" type="date" id="pHasta" name="hasta" <?= Fechas::atributos() ?> value="<?= esc($periodo['valores']['hasta'] ?? '') ?>"></div>
        </div>
        <div class="form-group"><label class="form-label" for="pCat">Categoría</label>
            <select class="form-control" id="pCat" name="categoria"><option value="">Todas</option>
                <?php foreach ($categorias as $c): ?><option value="<?= (int) $c['id_categoria'] ?>"<?= $idCat === (int) $c['id_categoria'] ? ' selected' : '' ?>><?= esc($c['nombre_categoria']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group ancho"><label class="form-label" for="pDoc">Documento</label>
            <select class="form-control" id="pDoc" name="documento"><option value="">Todos</option>
                <?php foreach ($documentos as $d): ?><option value="<?= (int) $d['id_documento'] ?>"<?= $idDoc === (int) $d['id_documento'] ? ' selected' : '' ?>><?= esc($d['titulo']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group acciones-filtro"><button class="btn btn-primary solo-sin-js" type="submit">Aplicar</button><a class="btn btn-outline-sm" href="resultados-encuestas.php" data-limpiar-filtros="formPeriodo">Limpiar filtros</a></div>
    </form>
</section>

<div id="resultadosEstadisticas">
<div class="kpi-grid" style="max-width:none;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
    <div class="kpi-card"><div class="kpi-header"><h3>Respuestas</h3></div><div class="kpi-body"><p class="kpi-value"><?= $resumen['total'] ?></p><p class="kpi-trend text-muted"><?= esc($variacion($resumen['total'], $anterior['total'])) ?></p></div></div>
    <div class="kpi-card"><div class="kpi-header"><h3>Facilidad de acceso</h3></div><div class="kpi-body"><p class="kpi-value"><?= $suficiente ? $dec($resumen['promedio']) : '–' ?><span class="value-sub"> / 5</span></p><p class="kpi-trend text-muted"><?= $suficiente ? 'Período anterior: ' . ($anterior['total'] >= $k ? $dec($anterior['promedio']) : 'datos insuficientes') : 'Datos insuficientes' ?></p></div></div>
    <div class="kpi-card"><div class="kpi-header"><h3>Consideran útil la información</h3></div><div class="kpi-body"><p class="kpi-value"><?= $suficiente ? $pct($resumen['utiles'], $resumen['total']) . ' %' : '–' ?></p><p class="kpi-trend text-muted">«Sí, muy útil» + «Sí»</p></div></div>
    <div class="kpi-card"><div class="kpi-header"><h3>Con comentario</h3></div><div class="kpi-body"><p class="kpi-value"><?= $suficiente ? $pct($resumen['con_comentario'], $resumen['total']) . ' %' : '–' ?></p><p class="kpi-trend text-muted"><?= $resumen['con_comentario'] ?> comentario(s)</p></div></div>
</div>

<div class="form-grid" style="margin-top:24px">
    <section class="card col-main">
        <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">bar_chart</span></div><h2 class="card-title">Evolución: respuestas por <?= esc($serie['granularidad']) ?></h2></div>
        <div class="grafico-columnas" role="img" aria-label="Cantidad de respuestas por <?= esc($serie['granularidad']) ?>">
            <?php foreach ($serie['puntos'] as $pt): ?>
                <div class="col" title="<?= esc($pt['etiqueta'] . ': ' . $pt['n'] . ' respuesta(s)') ?>"><span class="valor"><?= $pt['n'] ?: '' ?></span><span class="barra" style="height:<?= round($pt['n'] * 100 / $maxN, 1) ?>%"></span></div>
            <?php endforeach; ?>
        </div>
        <div class="grafico-etiquetas"><?php foreach ($serie['puntos'] as $pt): ?><span><?= esc($pt['etiqueta']) ?></span><?php endforeach; ?></div>
        <hr class="separador">
        <p class="form-label">Facilidad de acceso promedio (1 a 5) por <?= esc($serie['granularidad']) ?></p>
        <div class="grafico-columnas" style="height:140px" role="img" aria-label="Promedio de facilidad por período">
            <?php foreach ($serie['puntos'] as $pt): $ok = $pt['n'] >= $k; ?>
                <div class="col" title="<?= esc($pt['etiqueta'] . ': ' . ($ok ? $dec($pt['promedio']) : ($pt['n'] > 0 ? 'menos de ' . $k . ' respuestas' : 'sin respuestas'))) ?>">
                    <span class="valor"><?= $ok ? $dec($pt['promedio']) : '' ?></span>
                    <span class="barra<?= $ok ? '' : ' oculta' ?>" style="height:<?= $ok ? round($pt['promedio'] * 20, 1) : ($pt['n'] > 0 ? 8 : 0) ?>%;background-color:<?= $ok ? 'var(--success)' : '' ?>"></span></div>
            <?php endforeach; ?>
        </div>
        <div class="grafico-etiquetas"><?php foreach ($serie['puntos'] as $pt): ?><span><?= esc($pt['etiqueta']) ?></span><?php endforeach; ?></div>
        <p class="texto-pequeno" style="margin-top:6px">Las barras rayadas indican períodos con menos de <?= $k ?> respuestas: el promedio no se muestra para proteger el anonimato.</p>
    </section>
    <section class="card">
        <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">star</span></div><h2 class="card-title">Distribución</h2></div>
        <?php if (!$suficiente): ?>
            <p class="texto-pequeno">Datos insuficientes para mostrar la distribución (menos de <?= $k ?> respuestas).</p>
        <?php else: ?>
            <p class="form-label">Facilidad de acceso</p>
            <div class="barras-horizontales">
                <?php for ($i = 5; $i >= 1; $i--): ?>
                    <div class="fila"><span><?= $i ?> estrella<?= $i > 1 ? 's' : '' ?></span><span class="pista"><span class="relleno escala-<?= $i ?>" style="width:<?= $pct($distCal[$i], $resumen['total']) ?>%"></span></span><span class="num"><?= $pct($distCal[$i], $resumen['total']) ?> %</span></div>
                <?php endfor; ?>
            </div>
            <hr class="separador">
            <p class="form-label">Utilidad de la información</p>
            <div class="barras-horizontales">
                <?php // Misma escala que las estrellas: de «Para nada útil» (rojo) a «Sí, muy útil» (verde oscuro)
                foreach (EncuestaModelo::ETIQUETAS_UTILIDAD as $clave => $texto): $color = 'escala-' . ['para_nada' => 1, 'no' => 2, 'regular' => 3, 'si' => 4, 'muy_util' => 5][$clave]; ?>
                    <div class="fila"><span><?= esc($texto) ?></span><span class="pista"><span class="relleno <?= $color ?>" style="width:<?= $pct($distUtil[$clave], $resumen['total']) ?>%"></span></span><span class="num"><?= $pct($distUtil[$clave], $resumen['total']) ?> %</span></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<div class="form-grid">
    <?php foreach ([['Por categoría (servicio)', $porCategoria, 'categoria'], ['Por documento', $porDocumento, 'documento']] as [$titulo, $filas, $tipo]): ?>
    <section class="card<?= $tipo === 'documento' ? ' col-main' : '' ?>">
        <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined"><?= $tipo === 'categoria' ? 'category' : 'description' ?></span></div><h2 class="card-title"><?= esc($titulo) ?></h2></div>
        <div class="table-responsive"><table class="data-table">
            <thead><tr><th><?= $tipo === 'categoria' ? 'Categoría' : 'Documento' ?></th><th>Respuestas</th><th>Facilidad</th><th>Útil</th></tr></thead>
            <tbody>
            <?php foreach ($filas as $r): $ok = (int) $r['total'] >= $k; ?>
                <tr><td><?= esc($r['nombre']) ?></td><td><?= (int) $r['total'] ?></td>
                    <td><?= $ok ? $dec((float) $r['promedio']) : '<span class="texto-pequeno">insuficiente</span>' ?></td>
                    <td class="sin-corte"><?= $ok ? $pct((int) $r['utiles'], (int) $r['total']) . '&nbsp;%' : '<span class="texto-pequeno">insuficiente</span>' ?></td></tr>
            <?php endforeach; ?>
            <?php if ($filas === []): ?><tr><td colspan="4" class="tabla-vacia">Sin respuestas en el período.</td></tr><?php endif; ?>
            </tbody></table></div>
    </section>
    <?php endforeach; ?>
</div>

<section class="card">
    <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">forum</span></div><h2 class="card-title">Comentarios recientes del período</h2>
        <?php if ($verComentarios): ?><div class="acciones-cabecera"><a class="btn btn-outline-sm" href="gestion-encuestas.php">Ver todos / moderar</a></div><?php endif; ?></div>
    <?php if (!$verComentarios): ?>
        <p class="texto-pequeno">Su usuario no tiene permiso para leer los comentarios libres (pueden contener información sensible).</p>
    <?php elseif ($comentarios === []): ?>
        <p class="texto-pequeno">Sin comentarios en el período.</p>
    <?php else: foreach ($comentarios as $c): ?>
        <div style="border-bottom:1px solid var(--surface-variant);padding:10px 0">
            <p><?= nl2br(esc($c['comentario'])) ?></p>
            <p class="texto-pequeno"><?= esc($c['titulo']) ?> · Facilidad <?= (int) $c['calificacion_acceso'] ?>/5 · <?= esc(EncuestaModelo::ETIQUETAS_UTILIDAD[$c['utilidad']] ?? $c['utilidad']) ?> · <?= esc($c['periodo']) ?></p>
        </div>
    <?php endforeach; endif; ?>
</section>
</div>
<script>
(function () {
    // Muestra solo los campos del período elegido. Se registra ANTES que el filtro en tiempo real
    // (sigsm.js), así los campos de otros períodos ya están deshabilitados cuando se arma la consulta.
    function aplicar() {
        const elegido = document.querySelector('#formPeriodo input[name=tipo]:checked');
        const tipo = elegido ? elegido.value : 'anio';
        document.querySelectorAll('#formPeriodo [data-periodo]').forEach(function (g) {
            const activo = g.dataset.periodo === tipo;
            g.classList.toggle('periodo-inactivo', !activo);
            g.querySelectorAll('input').forEach(function (i) { i.disabled = !activo; });
        });
    }
    document.addEventListener('change', function (e) { if (e.target.matches('#formPeriodo input[name=tipo]')) { aplicar(); } });
    document.addEventListener('sigsm:actualizado', aplicar);
    aplicar();
})();
</script>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
