<?php
/*
 * Límites de fechas del sistema (validación en SERVIDOR; las vistas usan los mismos
 * valores para los atributos min/max de los selectores).
 *
 *  - Consultas históricas (estadísticas, historial, auditoría): desde la fecha de inicio
 *    del sistema (parámetro "sistema.fecha_inicio") hasta hoy.
 *  - Operación futura (solicitudes, planificación, reservas, agenda): hasta 1 año adelante.
 *  - Calendario de fechas especiales y vigencia de delegaciones: hasta 5 años adelante.
 *  - Nunca se acepta una fecha imposible (31/02) ni un intervalo invertido.
 */
declare(strict_types=1);

require_once __DIR__ . '/Parametros.php';

final class Fechas
{
    public const AÑOS_FUTURO = 1;

    public static function hoy(): DateTimeImmutable
    {
        return new DateTimeImmutable('today');
    }

    /** Primera fecha admitida (parámetro configurable; si fuera inválido, 2025-01-01). */
    public static function inicioSistema(): DateTimeImmutable
    {
        $f = DateTimeImmutable::createFromFormat('!Y-m-d', Parametros::texto('sistema.fecha_inicio'));
        $min = new DateTimeImmutable('2000-01-01');
        return ($f === false || $f < $min || $f > self::hoy()) ? new DateTimeImmutable('2025-01-01') : $f;
    }

    /** Último día admitido para operación futura. */
    public static function maximoFuturo(): DateTimeImmutable
    {
        return self::hoy()->modify('+' . self::AÑOS_FUTURO . ' year');
    }

    /** Último día admitido para calendario de fechas especiales y vigencias de roles. */
    public static function maximoCalendario(): DateTimeImmutable
    {
        return self::hoy()->modify('+5 years');
    }

    /** ¿La fecha está dentro de [inicio del sistema, $max]? */
    public static function dentroDeLimites(DateTimeImmutable $f, DateTimeImmutable $max): bool
    {
        return $f >= self::inicioSistema() && $f <= $max->setTime(23, 59, 59);
    }

    /**
     * Valida una franja horaria (asignaciones, indisponibilidades). Devuelve el mensaje de
     * error o null si es válida: fin posterior al inicio, ambos dentro de los límites del
     * sistema (operación futura) y duración máxima en horas.
     */
    public static function errorFranja(DateTimeImmutable $ini, DateTimeImmutable $fin, int $maxHoras): ?string
    {
        if ($fin <= $ini) {
            return 'El fin debe ser posterior al inicio.';
        }
        if (!self::dentroDeLimites($ini, self::maximoFuturo()) || !self::dentroDeLimites($fin, self::maximoFuturo())) {
            return 'Las fechas deben estar entre el ' . self::inicioSistema()->format('d/m/Y') . ' y el ' . self::maximoFuturo()->format('d/m/Y') . '.';
        }
        if ($fin->getTimestamp() - $ini->getTimestamp() > $maxHoras * 3600) {
            return 'La franja no puede superar ' . ($maxHoras % 24 === 0 ? ($maxHoras / 24) . ' día(s)' : $maxHoras . ' horas') . '.';
        }
        return null;
    }

    /** Fecha Y-m-d estricta (rechaza 31/02, años de 1 dígito, etc.). */
    public static function dia(?string $texto): ?DateTimeImmutable
    {
        if (!is_string($texto) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto)) {
            return null;
        }
        $f = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);
        return ($f !== false && $f->format('Y-m-d') === $texto) ? $f : null;
    }

    /** Fecha y hora Y-m-d\TH:i estricta (datetime-local). */
    public static function diaHora(?string $texto): ?DateTimeImmutable
    {
        if (!is_string($texto) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $texto)) {
            return null;
        }
        $f = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $texto);
        return ($f !== false && $f->format('Y-m-d\TH:i') === $texto) ? $f : null;
    }

    /** Ajusta una fecha al intervalo [min, max]. */
    public static function acotar(DateTimeImmutable $f, DateTimeImmutable $min, DateTimeImmutable $max): DateTimeImmutable
    {
        return $f < $min ? $min : ($f > $max ? $max : $f);
    }

    /**
     * Rango de consulta [desde, hasta] (ambos inclusive, días) validado y acotado.
     * Si llega invertido se ordena. Devuelve strings Y-m-d.
     * @return array{0:string,1:string}
     */
    public static function rangoConsulta(?string $desde, ?string $hasta, DateTimeImmutable $porDefectoDesde, bool $permitirFuturo = false): array
    {
        $min = self::inicioSistema();
        $max = $permitirFuturo ? self::maximoFuturo() : self::hoy();
        $d = self::acotar(self::dia($desde) ?? $porDefectoDesde, $min, $max);
        $h = self::acotar(self::dia($hasta) ?? $max, $min, $max);
        if ($d > $h) {
            [$d, $h] = [$h, $d];
        }
        return [$d->format('Y-m-d'), $h->format('Y-m-d')];
    }

    /** Atributos min/max para <input type="datetime-local"> de operación (desde $min o el inicio del sistema). */
    public static function atributosHora(?DateTimeImmutable $min = null, ?DateTimeImmutable $max = null): string
    {
        $min ??= self::inicioSistema();
        $max ??= self::maximoFuturo();
        return 'min="' . $min->format('Y-m-d\TH:i') . '" max="' . $max->format('Y-m-d') . 'T23:59"';
    }

    /** Atributos HTML min/max para un <input type="date">. */
    public static function atributos(bool $permitirFuturo = false): string
    {
        $max = $permitirFuturo ? self::maximoFuturo() : self::hoy();
        return 'min="' . self::inicioSistema()->format('Y-m-d') . '" max="' . $max->format('Y-m-d') . '"';
    }
}
