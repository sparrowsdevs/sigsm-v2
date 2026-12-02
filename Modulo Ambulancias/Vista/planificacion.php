<?php
/*
 * Planificación de traslados (gestor) / Mis traslados asignados (personal de traslado).
 * - Gestor: asigna unidad + chofer + acompañante con franja horaria (reserva sin conflictos),
 *   reasigna, libera asignación, cancela.
 * - Personal: ve solo lo asignado a sí mismo; inicia y finaliza registrando la entrega.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/TrasladoModelo.php';
require_once __DIR__ . '/parciales.php';

$auth = new AuthController();
$auth->protegerVista(['traslados.planificacion.gestionar', 'traslados.ejecucion.operar']);
$paginaActual = 'planificacion';
$esGestor = Autorizacion::puede('traslados.planificacion.gestionar');
$tituloPagina = $esGestor ? 'Planificación de traslados' : 'Mis traslados asignados';
$yo = $auth->idUsuario();

$modelo = new TrasladoModelo();
$p = [];
if ($esGestor) {
    $cond = Autorizacion::condicionAlcance('traslados.planificacion.gestionar', 's.id_usuario_solicita', 's.id_area_solicitante', $p);
} elseif (Autorizacion::alcance('traslados.ejecucion.operar') === Autorizacion::GLOBAL) {
    $cond = '1 = 1';
} else {
    $cond = '(t.id_chofer = :yo OR t.id_enfermero = :yo2)';
    $p = [':yo' => $yo, ':yo2' => $yo];
}
$estado = is_string($_GET['estado'] ?? null) ? $_GET['estado'] : '';
$estados = array_column($modelo->estados(), 'nombre', 'codigo');
$filtro = ['estado' => isset($estados[$estado]) ? $estado : '', 'desde' => ($fd = Fechas::dia(is_string($_GET['desde'] ?? null) ? $_GET['desde'] : null)) !== null ? Fechas::acotar($fd, Fechas::inicioSistema(), Fechas::maximoFuturo())->format('Y-m-d') : ''];
$paginacion = Paginacion::desdeUrl($modelo->contarListado($cond, $p, $filtro), 25);
$traslados = $modelo->listar($cond, $p, $filtro, $paginacion->porPagina, $paginacion->offset);
$conteo = $modelo->contarPorEstado($cond, $p);
$personal = $esGestor ? (new UsuarioModelo())->listarConPermiso('traslados.ejecucion.operar') : [];
$exigeAcomp = Parametros::booleano('traslados.exigir_acompanante');
$scriptsExtra = ['/Modulo%20Ambulancias/Vista/assets/js/planificacion.js'];

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= esc($tituloPagina) ?></h1>
        <p class="page-subtitle"><?= $esGestor ? 'Traslados aprobados: asigne unidad y personal en una franja horaria. El sistema impide reservar dos veces la misma unidad o persona.' : 'Traslados en los que usted figura como chofer o acompañante.' ?></p>
    </div>
    <?php if (Autorizacion::puede('flota.vehiculo.ver')): ?>
        <div class="acciones-cabecera"><a class="btn btn-outline-sm" href="/Modulo%20Flota/Vista/flota.php"><span class="material-symbols-outlined">calendar_view_day</span> Agenda de la flota</a></div>
    <?php endif; ?>
</div>

<div class="kpi-grid">
    <?php foreach ([['POR_ASIGNAR', 'Por asignar', 'pending_actions', 'bg-error-light'], ['ASIGNADO', 'Asignados', 'event_available', 'bg-verde'], ['EN_CURSO', 'En curso', 'local_shipping', 'bg-azul']] as [$c, $t, $i, $bg]): ?>
        <a class="kpi-card hover-primary" href="?estado=<?= $c ?>">
            <span class="material-symbols-outlined bg-icon"><?= $i ?></span>
            <div class="kpi-header"><h3><?= $t ?></h3><div class="kpi-icon-container <?= $bg ?>"><span class="material-symbols-outlined"><?= $i ?></span></div></div>
            <div class="kpi-body"><p class="kpi-value"><?= (int) ($conteo[$c] ?? 0) ?></p></div>
        </a>
    <?php endforeach; ?>
</div>

<section class="table-section">
    <form class="filtros-linea" method="get" id="filtrosPlanificacion" data-filtro-vivo="resultadosPlanificacion">
        <div class="form-group"><label class="form-label" for="fEstado">Estado</label>
            <select class="form-control" id="fEstado" name="estado"><option value="">Activos (por asignar, asignados y en curso)</option>
                <?php foreach ($estados as $c => $n): ?><option value="<?= esc($c) ?>"<?= $filtro['estado'] === $c ? ' selected' : '' ?>><?= esc($n) ?></option><?php endforeach; ?>
            </select></div>
        <div class="form-group"><label class="form-label" for="fDesde">Desde</label><input class="form-control" type="date" id="fDesde" name="desde" value="<?= esc($filtro['desde']) ?>" <?= Fechas::atributos(true) ?>></div>
        <div class="form-group acciones-filtro"><button class="btn btn-outline-sm solo-sin-js" type="submit">Aplicar</button><a class="btn btn-outline-sm" href="planificacion.php" data-limpiar-filtros="filtrosPlanificacion">Limpiar filtros</a></div>
    </form>
    <div id="resultadosPlanificacion">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Traslado</th><th>Tipo</th><th>Origen → destino</th><th>Franja</th><th>Unidad</th><th>Personal</th><th>Estado</th><th class="text-right">Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($traslados as $t):
                $codigo = TrasladoModelo::codigo((int) $t['id_traslado']);
                $mio = (int) $t['id_chofer'] === $yo || (int) $t['id_enfermero'] === $yo; ?>
                <tr data-id="<?= (int) $t['id_traslado'] ?>" data-codigo="<?= esc($codigo) ?>"
                    data-inicio="<?= esc(date('Y-m-d\TH:i', strtotime($t['hora_prevista']))) ?>" data-fin="<?= esc(date('Y-m-d\TH:i', strtotime($t['hora_fin_estimada'] ?? $t['hora_prevista']))) ?>"
                    data-elemento="<?= (int) $t['id_tipo_elemento'] ?>" data-vehiculo="<?= (int) $t['id_vehiculo'] ?>" data-chofer="<?= (int) $t['id_chofer'] ?>" data-acomp="<?= (int) $t['id_enfermero'] ?>"
                    data-entrega="<?= ($t['contiene_confidencial'] || $t['tipo_codigo'] === 'DOCUMENTACION') ? '1' : '0' ?>" data-confidencial="<?= (int) $t['contiene_confidencial'] ?>">
                    <td class="td-title"><a href="<?= esc(enlaceDetalle((int) $t['id_solicitud'])) ?>"><?= esc($codigo) ?></a><p class="td-subtitle"><?= esc(SolicitudModelo::codigo((int) $t['id_solicitud'])) ?></p></td>
                    <td><p class="td-title"><?= esc($t['tipo_nombre']) ?></p><?= chipsSolicitud($t + ['origen_legacy' => 0]) ?></td>
                    <td><?= esc($t['origen']) ?><br><span class="texto-pequeno">→ <?= esc($t['destino']) ?></span></td>
                    <td><?= esc(fechaCorta($t['hora_prevista'])) ?><p class="td-subtitle">hasta <?= esc($t['hora_fin_estimada'] ? date('H:i', strtotime($t['hora_fin_estimada'])) : '—') ?></p></td>
                    <td><?= $t['matricula'] ? esc(($t['identificador_interno'] ? $t['identificador_interno'] . ' · ' : '') . $t['matricula']) . '<p class="td-subtitle">' . esc($t['tipo_vehiculo']) . '</p>' : '<span class="text-muted">Sin asignar</span>' ?></td>
                    <td><?= $t['chofer'] ? esc($t['chofer']) . '<p class="td-subtitle">' . esc($t['acompanante'] ?? 'Sin acompañante') . '</p>' : '<span class="text-muted">Sin asignar</span>' ?></td>
                    <td><?= badgeTraslado($t['estado_codigo'], $t['estado_nombre']) ?></td>
                    <td class="text-right acciones-fila">
                        <?php if ($esGestor && in_array($t['estado_codigo'], ['POR_ASIGNAR', 'ASIGNADO'], true)): ?>
                            <button class="btn btn-primary" type="button" data-accion="asignar"><?= $t['estado_codigo'] === 'POR_ASIGNAR' ? 'Asignar' : 'Reasignar' ?></button>
                        <?php endif; ?>
                        <?php if ($t['estado_codigo'] === 'ASIGNADO' && ($esGestor || $mio)): ?>
                            <button class="icon-btn-small" type="button" data-accion="iniciar" title="Iniciar traslado"><span class="material-symbols-outlined">play_circle</span></button>
                        <?php endif; ?>
                        <?php if ($t['estado_codigo'] === 'EN_CURSO' && ($esGestor || $mio)): ?>
                            <button class="btn btn-exito" type="button" data-accion="finalizar">Finalizar</button>
                        <?php endif; ?>
                        <?php if ($esGestor && $t['estado_codigo'] === 'ASIGNADO'): ?>
                            <button class="icon-btn-small" type="button" data-accion="desasignar" title="Liberar asignación"><span class="material-symbols-outlined">undo</span></button>
                        <?php endif; ?>
                        <?php if ($esGestor && in_array($t['estado_codigo'], ['POR_ASIGNAR', 'ASIGNADO'], true)): ?>
                            <button class="icon-btn-small icon-btn-peligro" type="button" data-accion="cancelar" title="Cancelar traslado"><span class="material-symbols-outlined">cancel</span></button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($traslados === []): ?>
                <tr><td class="tabla-vacia" colspan="8"><span class="material-symbols-outlined">local_shipping</span><p>No hay traslados para mostrar.</p></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= $paginacion->html('traslado(s)', $filtro) ?>
    </div>
</section>

<?php if ($esGestor): ?>
<div class="modal-fondo" id="modalAsignar" hidden>
    <div class="modal-caja modal-ancha" role="dialog" aria-modal="true" aria-labelledby="tituloAsignar">
        <div class="modal-cabecera"><h2 id="tituloAsignar">Asignar unidad y personal</h2>
            <button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formAsignar" novalidate>
            <input type="hidden" name="accion" value="asignar"><input type="hidden" name="id_traslado" id="asigId"><input type="hidden" id="asigElemento" name="id_tipo_elemento">
            <div class="input-grid">
                <div class="form-group"><label class="form-label" for="asigInicio">Inicio *</label><input class="form-control" type="datetime-local" id="asigInicio" name="inicio" <?= Fechas::atributosHora() ?> required></div>
                <div class="form-group"><label class="form-label" for="asigFin">Fin estimado *</label><input class="form-control" type="datetime-local" id="asigFin" name="fin" <?= Fechas::atributosHora() ?> required></div>
                <div class="form-group span-2"><label class="form-label" for="asigVehiculo">Unidad *</label>
                    <select class="form-control" id="asigVehiculo" name="id_vehiculo" required><option value="">Indique la franja para ver disponibilidad…</option></select>
                    <p class="ayuda-campo" id="ayudaVehiculo">Las unidades no disponibles aparecen deshabilitadas con el motivo.</p></div>
                <div class="form-group"><label class="form-label" for="asigChofer">Chofer *</label>
                    <select class="form-control" id="asigChofer" name="id_chofer" required><option value="">Seleccione…</option>
                        <?php foreach ($personal as $u): ?><option value="<?= (int) $u['id_usuario'] ?>"><?= esc($u['apellido'] . ', ' . $u['nombre']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label class="form-label" for="asigAcomp">Acompañante <?= $exigeAcomp ? '*' : '' ?></label>
                    <select class="form-control" id="asigAcomp" name="id_acompanante"><option value="">Sin acompañante</option>
                        <?php foreach ($personal as $u): ?><option value="<?= (int) $u['id_usuario'] ?>"><?= esc($u['apellido'] . ', ' . $u['nombre']) ?></option><?php endforeach; ?></select>
                    <?php if ($exigeAcomp): ?><p class="ayuda-campo">Configuración vigente: el chofer no viaja solo.</p><?php endif; ?></div>
                <div class="form-group span-2"><label class="form-label" for="asigObs">Observación</label><input class="form-control" id="asigObs" name="observacion" maxlength="500"></div>
            </div>
            <p class="ayuda-campo">Solo se listan personas con el rol «Personal de traslado» vigente.</p>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-primary" type="submit">Confirmar asignación</button></div>
        </form>
    </div>
</div>
<div class="modal-fondo" id="modalMotivo" hidden>
    <div class="modal-caja modal-chica" role="dialog" aria-modal="true" aria-labelledby="tituloMotivo">
        <div class="modal-cabecera"><h2 id="tituloMotivo">Motivo</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formMotivo" novalidate>
            <input type="hidden" name="accion" id="motivoAccion"><input type="hidden" name="id_traslado" id="motivoId">
            <p class="modal-resumen" id="motivoResumen"></p>
            <div class="form-group"><label class="form-label" for="motivoTexto">Motivo *</label><textarea class="form-control" id="motivoTexto" name="motivo" maxlength="1000" required></textarea></div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-peligro" type="submit">Confirmar</button></div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="modal-fondo" id="modalFinalizar" hidden>
    <div class="modal-caja" role="dialog" aria-modal="true" aria-labelledby="tituloFinalizar">
        <div class="modal-cabecera"><h2 id="tituloFinalizar">Finalizar traslado</h2><button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button></div>
        <form id="formFinalizar" novalidate>
            <input type="hidden" name="accion" value="finalizar"><input type="hidden" name="id_traslado" id="finId">
            <p class="modal-resumen" id="finResumen"></p>
            <div class="input-grid">
                <div class="form-group span-2"><label class="form-label" for="finReceptor">Recibido por (nombre completo) <span id="finReq"></span></label><input class="form-control" id="finReceptor" name="recibido_por_nombre" maxlength="150"></div>
                <div class="form-group"><label class="form-label" for="finDoc">Documento del receptor</label><input class="form-control" id="finDoc" name="recibido_por_documento" inputmode="numeric" maxlength="11"></div>
                <div class="form-group"><label class="form-label" for="finCargo">Cargo / servicio</label><input class="form-control" id="finCargo" name="recibido_por_cargo" maxlength="150"></div>
                <div class="form-group grupo-precinto"><label class="form-label" for="finPrecinto">Precinto o sobre</label>
                    <select class="form-control" id="finPrecinto" name="precinto_intacto"><option value="">—</option><option value="1">Llegó intacto</option><option value="0">Presentaba daños</option></select></div>
                <div class="form-group"><label class="form-label" for="finConforme">Conformidad</label>
                    <select class="form-control" id="finConforme" name="conforme"><option value="1">Entrega conforme</option><option value="0">Con observaciones</option></select></div>
                <div class="form-group span-2"><label class="form-label" for="finObs">Observación</label><input class="form-control" id="finObs" name="observacion" maxlength="500"></div>
            </div>
            <p class="mensaje-error" hidden></p>
            <div class="modal-pie"><button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button><button class="btn btn-exito" type="submit">Finalizar y registrar entrega</button></div>
        </form>
    </div>
</div>
<?php modalConfirmar(); ?>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
