<?php
/*
 * Definición (lista blanca) de los catálogos administrables sin tocar código.
 * Los nombres de tabla y columna salen SOLO de esta definición, nunca del cliente.
 * No se borran registros: se desactivan (los históricos siguen referenciándolos).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../Servicios Comunes/Configuracion/Fechas.php';

final class Catalogos
{
    public static function definiciones(): array
    {
        return [
            'area' => [
                'titulo' => 'Áreas', 'tabla' => 'area', 'id' => 'id_area', 'orden' => 'nombre', 'activo' => 'activo',
                'ayuda' => 'Áreas organizativas: definen la pertenencia de los usuarios y el alcance de los roles «de área».',
                'campos' => [
                    ['nombre', 'Nombre', 'texto', ['max' => 150, 'req' => true]],
                    ['descripcion', 'Descripción', 'texto', ['max' => 255]],
                ],
            ],
            'tipo_traslado' => [
                'titulo' => 'Tipos de traslado', 'tabla' => 'tipo_traslado', 'id' => 'id_tipo_traslado', 'orden' => 'orden, nombre', 'activo' => 'activo',
                'ayuda' => 'Las banderas definen qué datos pide el formulario. Catálogo inicial pendiente de validación del Hospital.',
                'campos' => [
                    ['codigo', 'Código', 'texto', ['max' => 40, 'req' => true, 'patron' => '/^[A-Z][A-Z0-9_]{1,39}$/', 'msg' => 'mayúsculas, números o guion bajo']],
                    ['nombre', 'Nombre', 'texto', ['max' => 100, 'req' => true]],
                    ['descripcion', 'Descripción', 'texto', ['max' => 255]],
                    ['requiere_paciente', 'Requiere datos de paciente', 'bool', []],
                    ['requiere_equipamiento', 'Requiere equipamiento (camilla, silla…)', 'bool', []],
                    ['requiere_descripcion_carga', 'Requiere describir la carga', 'bool', []],
                    ['admite_confidencial', 'Admite documentación confidencial', 'bool', []],
                    ['orden', 'Orden', 'entero', ['min' => 0, 'max' => 999]],
                ],
            ],
            'prioridad' => [
                'titulo' => 'Prioridades', 'tabla' => 'prioridad', 'id' => 'id_prioridad', 'orden' => 'nivel', 'activo' => 'activo',
                'ayuda' => 'Semáforo de prioridad de revisión. Los criterios clínicos los define el Hospital.',
                'campos' => [
                    ['codigo', 'Código', 'texto', ['max' => 30, 'req' => true, 'patron' => '/^[A-Z][A-Z0-9_]{1,29}$/', 'msg' => 'mayúsculas, números o guion bajo']],
                    ['nombre', 'Nombre', 'texto', ['max' => 60, 'req' => true]],
                    ['nivel', 'Nivel (mayor = más prioritario)', 'entero', ['min' => 1, 'max' => 99, 'req' => true]],
                    ['color', 'Color', 'enum', ['opciones' => ['verde' => 'Verde', 'amarillo' => 'Amarillo', 'rojo' => 'Rojo', 'gris' => 'Gris'], 'req' => true]],
                ],
            ],
            'ubicacion' => [
                'titulo' => 'Lugares institucionales', 'tabla' => 'ubicacion', 'id' => 'id_ubicacion', 'orden' => 'nombre', 'activo' => 'activo',
                'filtro' => 'es_institucional = 1', 'fijos' => ['es_institucional' => 1],
                'ayuda' => 'Orígenes y destinos frecuentes. Las direcciones particulares no se listan aquí.',
                'campos' => [
                    ['nombre', 'Nombre', 'texto', ['max' => 150, 'req' => true]],
                    ['calle', 'Calle', 'texto', ['max' => 150]],
                    ['numero_puerta', 'Número', 'texto', ['max' => 20]],
                    ['esquina', 'Esquina', 'texto', ['max' => 150]],
                    ['localidad', 'Localidad', 'texto', ['max' => 100]],
                    ['referencia', 'Referencia', 'texto', ['max' => 255]],
                ],
            ],
            'calendario_especial' => [
                'titulo' => 'Calendario institucional', 'tabla' => 'calendario_especial', 'id' => 'id_fecha_especial', 'orden' => 'COALESCE(mes, MONTH(fecha)), COALESCE(dia, DAY(fecha))', 'activo' => 'activo',
                'ayuda' => 'Fechas especiales: se destacan en las solicitudes. Use mes/día para fechas anuales o una fecha puntual para feriados móviles. No es una urgencia médica.',
                'campos' => [
                    ['nombre', 'Nombre', 'texto', ['max' => 120, 'req' => true]],
                    ['fecha', 'Fecha puntual', 'fecha', []],
                    ['mes', 'Mes (anual)', 'entero', ['min' => 1, 'max' => 12]],
                    ['dia', 'Día (anual)', 'entero', ['min' => 1, 'max' => 31]],
                    ['tipo', 'Tipo', 'enum', ['opciones' => ['feriado' => 'Feriado', 'institucional' => 'Institucional', 'otro' => 'Otro'], 'req' => true]],
                    ['nivel_alerta', 'Alerta', 'enum', ['opciones' => ['informativa' => 'Informativa', 'importante' => 'Importante'], 'req' => true]],
                    ['anticipacion_dias', 'Anticipación sugerida (días)', 'entero', ['min' => 0, 'max' => 90]],
                    ['observaciones', 'Observaciones', 'texto', ['max' => 255]],
                ],
            ],
            'categoria' => [
                'titulo' => 'Categorías de documentos', 'tabla' => 'categoria', 'id' => 'id_categoria', 'orden' => 'nombre_categoria', 'activo' => 'activo',
                'ayuda' => 'Servicios para clasificar documentos y encuestas.',
                'campos' => [
                    ['nombre_categoria', 'Nombre', 'texto', ['max' => 150, 'req' => true]],
                    ['descripcion', 'Descripción', 'texto', ['max' => 255]],
                ],
            ],
        ];
    }

    /** Valida y normaliza los valores enviados según la definición. */
    public static function valores(array $def, array $entrada): array
    {
        $valores = [];
        foreach ($def['campos'] as [$col, $etiqueta, $tipo, $op]) {
            $v = $entrada[$col] ?? null;
            switch ($tipo) {
                case 'bool':
                    $valores[$col] = ($v === '1' || $v === 'on') ? 1 : 0;
                    break;
                case 'entero':
                    $v = trim((string) $v);
                    if ($v === '') {
                        if (!empty($op['req'])) {
                            throw new ReglaDeNegocioException("Complete «{$etiqueta}».");
                        }
                        $valores[$col] = $col === 'orden' || $col === 'anticipacion_dias' ? 0 : null;
                        break;
                    }
                    if (!preg_match('/^\d{1,4}$/', $v) || (int) $v < ($op['min'] ?? 0) || (int) $v > ($op['max'] ?? 9999)) {
                        throw new ReglaDeNegocioException("«{$etiqueta}» debe ser un número entre " . ($op['min'] ?? 0) . ' y ' . ($op['max'] ?? 9999) . '.');
                    }
                    $valores[$col] = (int) $v;
                    break;
                case 'fecha':
                    $v = trim((string) $v);
                    if ($v === '') {
                        $valores[$col] = null;
                        break;
                    }
                    $f = Fechas::dia($v);
                    if ($f === null || !Fechas::dentroDeLimites($f, Fechas::maximoCalendario())) {
                        throw new ReglaDeNegocioException("«{$etiqueta}» debe ser una fecha válida entre el " . Fechas::inicioSistema()->format('d/m/Y') . ' y el ' . Fechas::maximoCalendario()->format('d/m/Y') . '.');
                    }
                    $valores[$col] = $f->format('Y-m-d');
                    break;
                case 'enum':
                    if (!array_key_exists((string) $v, $op['opciones'])) {
                        throw new ReglaDeNegocioException("Seleccione «{$etiqueta}».");
                    }
                    $valores[$col] = (string) $v;
                    break;
                default:
                    $v = trim(preg_replace('/\s+/', ' ', (string) $v));
                    if ($v === '' && !empty($op['req'])) {
                        throw new ReglaDeNegocioException("Complete «{$etiqueta}».");
                    }
                    if (mb_strlen($v) > ($op['max'] ?? 255)) {
                        throw new ReglaDeNegocioException("«{$etiqueta}» admite hasta {$op['max']} caracteres.");
                    }
                    if ($v !== '' && isset($op['patron']) && !preg_match($op['patron'], $v)) {
                        throw new ReglaDeNegocioException("«{$etiqueta}»: {$op['msg']}.");
                    }
                    $valores[$col] = $v === '' ? null : $v;
            }
        }
        if ($def['tabla'] === 'calendario_especial') {
            $puntual = $valores['fecha'] !== null;
            $anual = $valores['mes'] !== null && $valores['dia'] !== null;
            if ($puntual === $anual) {
                throw new ReglaDeNegocioException('Indique una fecha puntual O bien mes y día (fecha anual), no ambas.');
            }
            if ($anual && !checkdate($valores['mes'], $valores['dia'], 2024)) {
                throw new ReglaDeNegocioException('El día no existe en ese mes.');
            }
            if ($puntual) {
                $valores['mes'] = null;
                $valores['dia'] = null;
            }
        }
        return $valores;
    }
}
