<?php
/*
 * Nueva solicitud de traslado (V2). Conserva el diseño del formulario V1
 * (form-traslado.css: tarjetas numeradas, ruta con origen/destino y tarjeta resumen).
 * Los campos visibles dependen del TIPO de traslado (banderas del catálogo); el servidor
 * vuelve a validar todo. La asignación de unidad y personal ya no se hace aquí: la realiza
 * el gestor después de aprobar.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Autenticacion/AuthController.php';
require_once __DIR__ . '/../Modelo/SolicitudModelo.php';

$auth = new AuthController();
$auth->protegerVista('traslados.solicitud.crear');
$paginaActual = 'nueva-solicitud';
$tituloPagina = 'Nueva solicitud de traslado';
$estilosExtra = ['/Modulo%20Ambulancias/Vista/assets/css/form-traslado.css'];
$scriptsExtra = ['/Modulo%20Ambulancias/Vista/assets/js/form-traslado.js'];

$modelo = new SolicitudModelo();
$tipos = $modelo->tiposTraslado();
$prioridades = $modelo->prioridades();
$ubicaciones = $modelo->ubicacionesInstitucionales();
$elementos = $modelo->tiposElemento();
$areaUsuario = null;
if (!empty($_SESSION['id_area'])) {
    $c = Conexion::obtenerConexion()->prepare('SELECT nombre FROM area WHERE id_area = :a');
    $c->execute([':a' => (int) $_SESSION['id_area']]);
    $areaUsuario = $c->fetchColumn() ?: null;
}
$fechaMinima = date('Y-m-d\TH:i');

/** Bloque de origen o destino: lugar institucional o dirección estructurada. */
function bloqueUbicacion(string $clave, string $titulo, array $ubicaciones): void
{
    ?>
    <div class="route-content form-group" data-ubicacion="<?= esc($clave) ?>">
        <span class="form-label"><?= esc($titulo) ?> <span class="text-error">*</span></span>
        <div class="chips" role="radiogroup" aria-label="Tipo de <?= esc($clave) ?>">
            <label class="casilla"><input type="radio" name="<?= esc($clave) ?>_modo" value="institucional" checked> Lugar del Hospital / institución</label>
            <label class="casilla"><input type="radio" name="<?= esc($clave) ?>_modo" value="direccion"> Otra dirección</label>
        </div>
        <div class="modo-institucional" style="margin-top:8px">
            <select class="form-control" name="id_<?= esc($clave) ?>" id="id_<?= esc($clave) ?>" aria-label="<?= esc($titulo) ?> institucional">
                <option value="">Seleccione…</option>
                <?php foreach ($ubicaciones as $u): ?>
                    <option value="<?= (int) $u['id_ubicacion'] ?>"><?= esc($u['nombre'] . ($u['calle'] ? ' — ' . $u['calle'] . ' ' . $u['numero_puerta'] : '')) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="modo-direccion input-grid campo-oculto" style="margin-top:8px">
            <div class="form-group"><label class="form-label" for="<?= esc($clave) ?>_calle">Calle principal *</label><input class="form-control" id="<?= esc($clave) ?>_calle" name="<?= esc($clave) ?>_calle" maxlength="150" autocomplete="off"></div>
            <div class="form-group"><label class="form-label" for="<?= esc($clave) ?>_numero">Número de puerta *</label><input class="form-control" id="<?= esc($clave) ?>_numero" name="<?= esc($clave) ?>_numero" maxlength="20" placeholder="Ej.: 1453 o S/N" autocomplete="off"></div>
            <div class="form-group"><label class="form-label" for="<?= esc($clave) ?>_esquina">Esquina</label><input class="form-control" id="<?= esc($clave) ?>_esquina" name="<?= esc($clave) ?>_esquina" maxlength="150" autocomplete="off"></div>
            <div class="form-group"><label class="form-label" for="<?= esc($clave) ?>_localidad">Localidad *</label><input class="form-control" id="<?= esc($clave) ?>_localidad" name="<?= esc($clave) ?>_localidad" maxlength="100" value="Montevideo" autocomplete="off"></div>
            <div class="form-group span-2"><label class="form-label" for="<?= esc($clave) ?>_referencia">Referencia adicional</label><input class="form-control" id="<?= esc($clave) ?>_referencia" name="<?= esc($clave) ?>_referencia" maxlength="255" placeholder="Ej.: portón verde, apto. 3, policlínica…" autocomplete="off"></div>
        </div>
    </div>
    <?php
}

require __DIR__ . '/../../Servicios Comunes/Vista General/encabezado.php';
?>
<div class="page-header">
    <div>
        <div class="breadcrumb">
            <a href="mis-solicitudes.php">Traslados</a>
            <span class="material-symbols-outlined" style="font-size: 16px;">chevron_right</span>
            <span class="active">Nueva solicitud</span>
        </div>
        <h1 class="page-title">Nueva Solicitud de Traslado</h1>
        <p class="page-subtitle">Complete los datos. La solicitud quedará pendiente hasta que un responsable la apruebe.</p>
    </div>
</div>

<div class="alerta alerta-error" id="mensajeError" role="alert" hidden></div>
<div class="alerta alerta-exito" id="mensajeExito" role="status" hidden>
    <span id="textoExito"></span>
    <a href="mis-solicitudes.php">Ir a Mis solicitudes</a>
</div>

<form id="transfer-form" class="form-grid" novalidate>
    <input type="hidden" name="accion" value="crear">
    <div class="col-main">
        <section class="card">
            <div class="card-header">
                <div class="card-icon"><span class="material-symbols-outlined">category</span></div>
                <h2 class="card-title">1. ¿Qué se traslada?</h2>
            </div>
            <div class="input-grid">
                <div class="form-group">
                    <label class="form-label" for="idTipoTraslado">Tipo de traslado <span class="text-error">*</span></label>
                    <select class="form-control" id="idTipoTraslado" name="id_tipo_traslado" required>
                        <option disabled selected value="">Seleccione el tipo…</option>
                        <?php foreach ($tipos as $t): ?>
                            <option value="<?= (int) $t['id_tipo_traslado'] ?>"
                                data-paciente="<?= (int) $t['requiere_paciente'] ?>" data-equipamiento="<?= (int) $t['requiere_equipamiento'] ?>"
                                data-carga="<?= (int) $t['requiere_descripcion_carga'] ?>" data-confidencial="<?= (int) $t['admite_confidencial'] ?>"
                                data-descripcion="<?= esc($t['descripcion']) ?>"><?= esc($t['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="ayuda-campo" id="ayudaTipo"></p>
                </div>
                <div class="form-group">
                    <label class="form-label" for="idPrioridad">Prioridad <span class="text-error">*</span></label>
                    <select class="form-control" id="idPrioridad" name="id_prioridad" required>
                        <?php foreach ($prioridades as $i => $p): ?>
                            <option value="<?= (int) $p['id_prioridad'] ?>"<?= $i === 0 ? ' selected' : '' ?>><?= esc($p['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="ayuda-campo">La prioridad orienta la revisión. No reemplaza los canales de urgencia médica.</p>
                </div>

                <div class="form-group grupo-paciente campo-oculto">
                    <label class="form-label" for="ciPaciente">Cédula del paciente <span class="text-error">*</span></label>
                    <input class="form-control" id="ciPaciente" name="ci_paciente" type="text" inputmode="numeric" maxlength="11" autocomplete="off" placeholder="Ej: 12345678">
                    <p class="ayuda-campo">Sin puntos ni guion (7 u 8 dígitos). Si ya está registrada, se conservan sus datos.</p>
                </div>
                <div class="form-group grupo-equipamiento campo-oculto">
                    <label class="form-label" for="idTipoElemento">Equipamiento necesario <span class="text-error">*</span></label>
                    <select class="form-control" id="idTipoElemento" name="id_tipo_elemento">
                        <option disabled selected value="">Seleccione…</option>
                        <?php foreach ($elementos as $e): ?>
                            <option value="<?= (int) $e['id_tipo_elemento'] ?>"><?= esc($e['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group grupo-paciente campo-oculto">
                    <label class="form-label" for="nombrePaciente">Nombre <span class="text-error">*</span></label>
                    <input class="form-control" id="nombrePaciente" name="nombre_paciente" type="text" maxlength="100" autocomplete="off">
                </div>
                <div class="form-group grupo-paciente campo-oculto">
                    <label class="form-label" for="apellidoPaciente">Apellido <span class="text-error">*</span></label>
                    <input class="form-control" id="apellidoPaciente" name="apellido_paciente" type="text" maxlength="100" autocomplete="off">
                </div>
                <div class="form-group span-2 grupo-carga campo-oculto">
                    <label class="form-label" for="detalleCarga">Descripción de lo que se traslada <span class="text-error">*</span></label>
                    <textarea class="form-control" id="detalleCarga" name="detalle_carga" maxlength="500" placeholder="Ej.: 2 cajas de documentación, conservadora con muestras, 3 funcionarios…"></textarea>
                </div>
                <div class="form-group span-2 grupo-confidencial campo-oculto">
                    <label class="casilla"><input type="checkbox" id="contieneConfidencial" name="contiene_confidencial" value="1">
                        <span><strong>Incluye documentación confidencial.</strong> El detalle solo lo verán los usuarios autorizados y la entrega deberá registrarse.</span></label>
                </div>
            </div>
            <div class="input-grid grupo-detalle-confidencial campo-oculto">
                <div class="form-group span-2">
                    <label class="form-label" for="confDescripcion">Detalle confidencial <span class="text-error">*</span></label>
                    <textarea class="form-control" id="confDescripcion" name="conf_descripcion" maxlength="1000" placeholder="Descripción restringida del contenido (no incluya datos innecesarios)."></textarea>
                </div>
                <div class="form-group"><label class="form-label" for="confBultos">Cantidad de bultos / sobres</label><input class="form-control" id="confBultos" name="conf_bultos" type="number" min="1" max="999"></div>
                <div class="form-group"><label class="form-label" for="confPrecinto">Identificador de precinto</label><input class="form-control" id="confPrecinto" name="conf_precinto" maxlength="80"></div>
                <div class="form-group"><label class="form-label" for="confDestinatario">Destinatario</label><input class="form-control" id="confDestinatario" name="conf_destinatario" maxlength="150"></div>
                <div class="form-group"><label class="form-label" for="confCargo">Cargo del destinatario</label><input class="form-control" id="confCargo" name="conf_cargo" maxlength="150"></div>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div class="card-icon"><span class="material-symbols-outlined">route</span></div>
                <h2 class="card-title">2. Origen y destino</h2>
            </div>
            <div class="route-container">
                <div class="route-line"></div>
                <div class="route-step">
                    <div class="step-icon origin"><span class="material-symbols-outlined">trip_origin</span></div>
                    <?php bloqueUbicacion('origen', 'Origen', $ubicaciones); ?>
                </div>
                <div class="route-step">
                    <div class="step-icon dest"><span class="material-symbols-outlined" style="font-variation-settings: 'FILL' 1;">location_on</span></div>
                    <?php bloqueUbicacion('destino', 'Destino', $ubicaciones); ?>
                </div>
            </div>
            <label class="casilla"><input type="checkbox" name="con_retorno" value="1"> El traslado incluye retorno al origen.</label>
        </section>

        <section class="card">
            <div class="card-header">
                <div class="card-icon"><span class="material-symbols-outlined">event</span></div>
                <h2 class="card-title">3. Fecha y observaciones</h2>
            </div>
            <div class="input-grid">
                <div class="form-group">
                    <label class="form-label" for="fechaHora">Fecha y hora solicitadas <span class="text-error">*</span></label>
                    <input class="form-control" id="fechaHora" name="fecha_hora" type="datetime-local" <?= Fechas::atributosHora(new DateTimeImmutable($fechaMinima)) ?> required>
                    <p class="ayuda-campo">Traslados programados. Las urgencias siguen los canales médicos habituales.</p>
                </div>
                <div class="form-group">
                    <div class="alerta alerta-aviso" id="avisoFechaEspecial" role="status" hidden></div>
                </div>
                <div class="form-group span-2">
                    <label class="form-label" for="observaciones">Observaciones</label>
                    <textarea class="form-control" id="observaciones" name="observaciones" maxlength="1000"></textarea>
                </div>
            </div>
        </section>
        <!-- 2.0.5: el mismo envío al final del formulario, para no tener que volver arriba -->
        <div class="envio-final">
            <button class="btn btn-action" type="submit" data-enviar-solicitud>
                <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' 1;">send</span>
                Enviar solicitud
            </button>
        </div>
    </div>

    <div class="col-side">
        <section class="summary-card">
            <h3>Resumen</h3>
            <ul class="summary-list">
                <li><span>Estado inicial:</span> <span class="val">Pendiente de aprobación</span></li>
                <li><span>Fecha de creación:</span> <span class="val">Hoy, <?= esc(date('d/m/Y')) ?></span></li>
                <li><span>Solicitante:</span> <span class="val"><?= esc(trim($_SESSION['nombre'] . ' ' . $_SESSION['apellido'])) ?></span></li>
                <li><span>Área:</span> <span class="val"><?= esc($areaUsuario ?? 'Sin área asignada') ?></span></li>
            </ul>
            <button class="btn btn-action" id="btnRegistrar" type="submit">
                <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' 1;">send</span>
                Enviar solicitud
            </button>
        </section>
    </div>
</form>
<?php require __DIR__ . '/../../Servicios Comunes/Vista General/pie.php'; ?>
