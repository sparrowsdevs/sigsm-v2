<?php
/* Ayudantes de presentación del módulo de traslados (distintivos y formatos coherentes). */
declare(strict_types=1);

function badgeSolicitud(string $codigo, string $nombre): string
{
    [$clase, $punto] = match ($codigo) {
        'PENDIENTE' => ['badge-warning', 'bg-warning'],
        'APROBADA' => ['badge-blue', 'bg-blue'],
        'RECHAZADA' => ['badge-error', 'bg-error'],
        default => ['badge-gray', 'bg-gray'],
    };
    return '<span class="badge ' . $clase . '"><span class="dot ' . $punto . '"></span>' . esc($nombre) . '</span>';
}

function badgeTraslado(?string $codigo, ?string $nombre): string
{
    if ($codigo === null) {
        return '<span class="texto-pequeno">—</span>';
    }
    [$clase, $punto, $pulso] = match ($codigo) {
        'POR_ASIGNAR' => ['badge-warning', 'bg-warning', false],
        'ASIGNADO' => ['badge-blue', 'bg-blue', false],
        'EN_CURSO' => ['badge-blue', 'bg-blue', true],
        'FINALIZADO' => ['badge-success', 'bg-success', false],
        default => ['badge-gray', 'bg-gray', false],
    };
    return '<span class="badge ' . $clase . '"><span class="dot ' . $punto . ($pulso ? ' animate-pulse' : '') . '"></span>' . esc($nombre) . '</span>';
}

function chipsSolicitud(array $s): string
{
    $html = '<span class="prioridad prioridad-' . esc($s['prioridad_color']) . '" title="Prioridad">' . esc($s['prioridad_nombre']) . '</span>';
    if (!empty($s['nombre_fecha_especial'])) {
        $html .= ' <span class="chip-especial" title="Fecha especial del calendario institucional (no es una urgencia)"><span class="material-symbols-outlined">event</span>' . esc($s['nombre_fecha_especial']) . '</span>';
    }
    if (!empty($s['contiene_confidencial'])) {
        $html .= ' <span class="chip-confidencial" title="Incluye documentación confidencial"><span class="material-symbols-outlined">lock</span>Confidencial</span>';
    }
    if (!empty($s['con_retorno'])) {
        $html .= ' <span class="badge badge-outline">Con retorno</span>';
    }
    if (!empty($s['origen_legacy'])) {
        $html .= ' <span class="badge badge-outline" title="Registrada en V1, sin circuito de aprobación">Histórico V1</span>';
    }
    return '<div class="chips">' . $html . '</div>';
}

function fechaCorta(?string $fecha): string
{
    return $fecha ? date('d/m/Y H:i', strtotime($fecha)) : '—';
}

/** CI enmascarada para listados: 3.4••.•••-0 → solo primer dígito y último. */
function ciEnmascarada(?string $ci): string
{
    if ($ci === null || $ci === '') {
        return '';
    }
    return mb_substr($ci, 0, 1) . str_repeat('•', max(0, strlen($ci) - 2)) . mb_substr($ci, -1);
}

/** Descripción breve del objeto trasladado para listados (sin datos personales completos). */
function objetoTrasladado(array $s): string
{
    if (!empty($s['ci_paciente'])) {
        $ini = mb_substr((string) $s['paciente_nombre'], 0, 1) . '. ' . $s['paciente_apellido'];
        return 'Paciente ' . $ini . ' · CI ' . ciEnmascarada($s['ci_paciente']) . (!empty($s['elemento']) ? ' · ' . $s['elemento'] : '');
    }
    return (string) ($s['detalle_carga'] ?? '');
}

function enlaceDetalle(int $idSolicitud): string
{
    return '/Modulo%20Ambulancias/Vista/seguimiento.php?id=' . $idSolicitud;
}

/** Modal de confirmación común (lo usa SIGSM.confirmar). */
function modalConfirmar(): void
{
    ?>
    <div class="modal-fondo" id="modalConfirmar" hidden>
        <div class="modal-caja modal-chica" role="alertdialog" aria-modal="true" aria-labelledby="tituloConfirmar">
            <div class="modal-cabecera">
                <h2 id="tituloConfirmar">Confirmar</h2>
                <button class="icon-btn-small" type="button" data-cerrar aria-label="Cerrar"><span class="material-symbols-outlined">close</span></button>
            </div>
            <p id="textoConfirmar"></p>
            <div class="modal-pie">
                <button class="btn btn-outline-sm" type="button" data-cerrar>Volver</button>
                <button class="btn btn-primary" type="button" id="btnConfirmar">Confirmar</button>
            </div>
        </div>
    </div>
    <?php
}
