<?php
/*
 * Gestión de flota: estado de cada unidad (derivado de reservas e indisponibilidades),
 * agenda del día, cambio de estado/limpieza, franjas de indisponibilidad e historial.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/FlotaModelo.php';

$auth = new AuthController();
$auth->protegerVista('flota.vehiculo.ver');
$paginaActual = 'flota';
$tituloPagina = 'Gestión de flota';
$scriptsExtra = ['/Modulo%20Flota/Vista/assets/js/flota.js'];

$modelo = new FlotaModelo();
$unidades = $modelo->listar(false);
$dia = ($fd = Fechas::dia(is_string($_GET['dia'] ?? null) ? $_GET['dia'] : null)) !== null
    ? Fechas::acotar($fd, Fechas::inicioSistema(), Fechas::maximoFuturo())->format('Y-m-d') : date('Y-m-d');
$agenda = $modelo->agendaDia($dia);
$puedeEstado = Autorizacion::puede('flota.vehiculo.gestionar');
$puedeIndisp = Autorizacion::puede('flota.disponibilidad.gestionar');
$estados = $modelo->estadosOperativos();
$resumen = ['Disponible' => 0, 'Reservada / en uso' => 0, 'No disponible' => 0];
foreach ($unidades as $u) {
    $sit = FlotaModelo::situacion($u)[0];
    $clave = $sit === 'Disponible' ? 'Disponible' : ($sit === 'Reservada / en uso' ? 'Reservada / en uso' : 'No disponible');
    $resumen[$clave]++;
}
$inicioDia = strtotime($dia . ' 00:00:00');
$posicion = static function (string $ini, string $fin) use ($inicioDia): array {
    $a = max(0, (strtotime($ini) - $inicioDia) / 86400);
    $b = min(1, (strtotime($fin) - $inicioDia) / 86400);
    return [round($a * 100, 2), round(max(0.5, ($b - $a) * 100), 2)];
};

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Gestión de flota</h1>
        <p class="page-subtitle">Estado actual de las unidades y su agenda. «Reservada» se calcula a partir de las asignaciones; no se carga a mano.</p>
    </div>
    <?php if (Autorizacion::puede('flota.vehiculo.gestionar')): ?>
        <div class="acciones-cabecera"><a class="btn btn-primary" href="vehiculos.php"><span class="material-symbols-outlined">directions_car</span> Administración de vehículos</a></div>
    <?php endif; ?>
</div>

<div class="kpi-grid">
    <?php foreach ([['Disponible', 'check_circle', 'bg-verde'], ['Reservada / en uso', 'local_shipping', 'bg-azul'], ['No disponible', 'build', 'bg-error-light']] as [$t, $i, $bg]): ?>
        <div class="kpi-card hover-primary"><span class="material-symbols-outlined bg-icon"><?= $i ?></span>
            <div class="kpi-header"><h3><?= $t === 'Disponible' ? 'Disponibles ahora' : ($t === 'No disponible' ? 'No disponibles' : 'Reservadas / en uso') ?></h3><div class="kpi-icon-container <?= $bg ?>"><span class="material-symbols-outlined"><?= $i ?></span></div></div>
            <div class="kpi-body"><p class="kpi-value"><?= $resumen[$t] ?></p><p class="kpi-trend text-muted">de <?= count($unidades) ?> unidades activas</p></div></div>
    <?php endforeach; ?>
</div>

<section class="table-section" style="margin-bottom:32px">
    <div class="table-toolbar"><h2 class="table-title">Unidades</h2></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Unidad</th><th>Tipo</th><th>Situación ahora</th><th>Estado operativo</th><th>Limpieza</th><th>Próxima reserva</th><th>Actualizado</th><th class="text-right">Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($unidades as $u):
                [$sit, $badge, $dot] = FlotaModelo::situacion($u); ?>
                <tr data-id="<?= (int) $u['id_vehiculo'] ?>" data-nombre="<?= esc(($u['identificador_interno'] ? $u['identificador_interno'] . ' · ' : '') . $u['matricula']) ?>"
                    data-estado="<?= (int) $u['id_estado_operativo'] ?>" data-limpieza="<?= esc($u['estado_limpieza']) ?>">
                    <td class="td-title"><?= esc($u['identificador_interno'] ?? '—') ?><p class="td-subtitle"><?= esc($u['matricula']) ?></p></td>
                    <td><?= esc($u['tipo']) ?></td>
                    <td><span class="badge <?= $badge ?>"><span class="dot <?= $dot ?>"></span><?= esc($sit) ?></span>
                        <?php if ($u['traslado_actual']): ?><p class="td-subtitle"><?= esc(sprintf('TR-%05d', (int) $u['traslado_actual'])) ?></p><?php endif; ?>
                        <?php if ($u['indisponible_ahora']): [$mot, $hasta] = explode('|', $u['indisponible_ahora']); ?><p class="td-subtitle">hasta <?= esc($hasta) ?> (<?= esc(FlotaModelo::MOTIVOS_INDISP[$mot] ?? $mot) ?>)</p><?php endif; ?></td>
                    <td><?= esc($u['estado_nombre']) ?></td>
                    <td><span class="badge <?= $u['estado_limpieza'] === 'limpio' ? 'badge-success' : 'badge-warning' ?>"><?= esc(FlotaModelo::LIMPIEZA[$u['estado_limpieza']]) ?></span></td>
                    <td><?= esc($u['proxima_reserva'] ?? '—') ?></td>
                    <td><p class="td-subtitle"><?= $u['fecha_actualizacion'] ? esc(date('d/m/Y H:i', strtotime($u['fecha_actualizacion']))) . '<br>' . esc($u['actualizado_por'] ?? '') : '—' ?></p></td>
                    <td class="text-right acciones-fila">
                        <button class="icon-btn-small" type="button" data-accion="historial" title="Historial y franjas"><span class="material-symbols-outlined">history</span></button>
                        <?php if ($puedeEstado): ?><button class="icon-btn-small" type="button" data-accion="estado" title="Cambiar estado / limpieza"><span class="material-symbols-outlined">build</span></button><?php endif; ?>
                        <?php if ($puedeIndisp): ?><button class="icon-btn-small" type="button" data-accion="indisponibilidad" title="Registrar indisponibilidad"><span class="material-symbols-outlined">event_busy</span></button><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($unidades === []): ?><tr><td class="tabla-vacia" colspan="8"><span class="material-symbols-outlined">directions_car</span><p>No hay unidades activas.</p></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="card-header"><div class="card-icon"><span class="material-symbols-outlined">calendar_view_day</span></div><h2 class="card-title">Agenda del día</h2>
        <form class="acciones-cabecera" method="get" id="filtrosAgenda" data-filtro-vivo="agendaDia"><input class="form-control" type="date" name="dia" value="<?= esc($dia) ?>" aria-label="Día" <?= Fechas::atributos(true) ?>><button class="btn btn-outline-sm solo-sin-js" type="submit">Ver</button></form></div>
    <div id="agendaDia">
    <div class="agenda">
        <div class="agenda-horas"><span></span><div class="horas"><?php for ($h = 0; $h < 24; $h += 2): ?><span><?= sprintf('%02d', $h) ?>h</span><?php endfor; ?></div></div>
        <?php foreach ($unidades as $u): ?>
            <div class="agenda-fila">
                <div class="unidad"><?= esc(($u['identificador_interno'] ? $u['identificador_interno'] . ' · ' : '') . $u['matricula']) ?></div>
                <div class="agenda-pista">
                    <?php foreach ($agenda['indisponibilidades'] as $i): if ((int) $i['id_vehiculo'] !== (int) $u['id_vehiculo']) { continue; } [$izq, $ancho] = $posicion($i['inicio'], $i['fin']); ?>
                        <span class="agenda-bloque indisp" style="left:<?= $izq ?>%;width:<?= $ancho ?>%" title="<?= esc((FlotaModelo::MOTIVOS_INDISP[$i['motivo']] ?? $i['motivo']) . ' ' . date('H:i', strtotime($i['inicio'])) . '–' . date('H:i', strtotime($i['fin']))) ?>"><?= esc(FlotaModelo::MOTIVOS_INDISP[$i['motivo']] ?? $i['motivo']) ?></span>
                    <?php endforeach; ?>
                    <?php foreach ($agenda['reservas'] as $r): if ((int) $r['id_vehiculo'] !== (int) $u['id_vehiculo']) { continue; } [$izq, $ancho] = $posicion($r['inicio'], $r['fin']); ?>
                        <span class="agenda-bloque<?= $r['estado_traslado'] === 'EN_CURSO' ? ' en-curso' : '' ?>" style="left:<?= $izq ?>%;width:<?= $ancho ?>%" title="<?= esc(sprintf('TR-%05d', (int) $r['id_traslado']) . ' · ' . $r['tipo'] . ' · ' . date('H:i', strtotime($r['inicio'])) . '–' . date('H:i', strtotime($r['fin']))) ?>"><?= esc(sprintf('TR-%05d', (int) $r['id_traslado'])) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    </div>
    <p class="texto-pequeno" style="margin-top:8px">Azul: reserva · Ámbar: en curso · Rayado: indisponibilidad.</p>
</section>

<div class="modal-fondo" id="modalHistorial" hidden>
    <div class="modal-caja modal-ancha" role="dialog" aria-modal="true" aria-labelledby="tituloHistorial">
        <div class="modal-cabecera"><h2 id="tituloHistorial">Historial</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <p class="form-label">Franjas de indisponibilidad vigentes</p>
        <div id="listaIndisp" class="texto-pequeno"></div>
        <hr class="separador">
        <p class="form-label">Cambios registrados</p>
        <div class="table-responsive"><table class="data-table"><thead><tr><th>Fecha</th><th>Cambio</th><th>Antes</th><th>Después</th><th>Usuario</th></tr></thead><tbody id="cuerpoHistorial"></tbody></table></div>
    </div>
</div>
<?php if ($puedeEstado): ?>
<div class="modal-fondo" id="modalEstado" hidden>
    <div class="modal-caja modal-chica" role="dialog" aria-modal="true" aria-labelledby="tituloEstado">
        <div class="modal-cabecera"><h2 id="tituloEstado">Estado de la unidad</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formEstado" novalidate>
            <input type="hidden" name="accion" value="estado"><input type="hidden" name="id_vehiculo" id="estadoId">
            <div class="form-group"><label class="form-label" for="estadoOp">Estado operativo</label>
                <select class="form-control" id="estadoOp" name="id_estado_operativo"><?php foreach ($estados as $e): ?><option value="<?= (int) $e['id_estado_operativo'] ?>"><?= esc($e['nombre']) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label" for="estadoLimp">Limpieza</label>
                <select class="form-control" id="estadoLimp" name="estado_limpieza"><?php foreach (FlotaModelo::LIMPIEZA as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach; ?></select></div>
            <div class="form-group"><label class="form-label" for="estadoObs">Motivo / observación *</label><textarea class="form-control" id="estadoObs" name="observacion" maxlength="500" required></textarea></div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-primary" type="submit">Guardar</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php if ($puedeIndisp): ?>
<div class="modal-fondo" id="modalIndisp" hidden>
    <div class="modal-caja" role="dialog" aria-modal="true" aria-labelledby="tituloIndisp">
        <div class="modal-cabecera"><h2 id="tituloIndisp">Registrar indisponibilidad</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formIndisp" novalidate>
            <input type="hidden" name="accion" value="indisponibilidad"><input type="hidden" name="id_vehiculo" id="indispId">
            <p class="modal-resumen">Ej.: «disponible hasta las 14:00» = franja desde las 14:00 hasta el fin del turno. No se permite si choca con reservas activas.</p>
            <div class="input-grid">
                <div class="form-group"><label class="form-label" for="indispIni">Desde *</label><input class="form-control" type="datetime-local" id="indispIni" name="inicio" <?= Fechas::atributosHora() ?> required></div>
                <div class="form-group"><label class="form-label" for="indispFin">Hasta *</label><input class="form-control" type="datetime-local" id="indispFin" name="fin" <?= Fechas::atributosHora() ?> required></div>
                <div class="form-group"><label class="form-label" for="indispMotivo">Motivo</label>
                    <select class="form-control" id="indispMotivo" name="motivo"><?php foreach (FlotaModelo::MOTIVOS_INDISP as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label class="form-label" for="indispObs">Observación</label><input class="form-control" id="indispObs" name="observacion" maxlength="255"></div>
            </div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-primary" type="submit">Registrar</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
<script>window.PUEDE_ANULAR_INDISP = <?= $puedeIndisp ? 'true' : 'false' ?>;</script>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
