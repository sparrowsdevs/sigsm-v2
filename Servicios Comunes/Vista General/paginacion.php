<?php
/*
 * Paginación del lado del SERVIDOR (LIMIT/OFFSET): la página solicitada se valida y se
 * acota al rango existente; los enlaces conservan los filtros YA VALIDADOS que indique la vista.
 */
declare(strict_types=1);

final class Paginacion
{
    public readonly int $pagina;
    public readonly int $paginas;
    public readonly int $offset;

    public function __construct(public readonly int $total, public readonly int $porPagina, mixed $solicitada)
    {
        $this->paginas = max(1, (int) ceil($total / max(1, $porPagina)));
        $p = is_string($solicitada) && preg_match('/^[1-9]\d{0,6}$/', $solicitada) ? (int) $solicitada : 1;
        $this->pagina = min($p, $this->paginas);
        $this->offset = ($this->pagina - 1) * $porPagina;
    }

    /** Lee "p" de la URL. */
    public static function desdeUrl(int $total, int $porPagina, string $param = 'p'): self
    {
        return new self($total, $porPagina, $_GET[$param] ?? null);
    }

    private function enlace(int $n, string $param, array $filtros): string
    {
        $q = array_filter($filtros, static fn ($v) => $v !== '' && $v !== null && $v !== 0 && $v !== false);
        $q[$param] = $n;
        return '?' . http_build_query($q);
    }

    /** Pie con «N resultados · Página X de Y» y botones Anterior / Siguiente. */
    public function html(string $sustantivo, array $filtros, string $param = 'p'): string
    {
        $desde = $this->total === 0 ? 0 : $this->offset + 1;
        $hasta = min($this->total, $this->offset + $this->porPagina);
        $h = '<div class="table-footer paginacion-pie"><p class="text-muted text-sm">';
        $h .= $this->total === 0 ? 'Sin resultados' : "Mostrando {$desde}–{$hasta} de {$this->total} " . esc($sustantivo);
        $h .= '</p><nav class="paginacion-servidor" aria-label="Paginación">';
        $h .= $this->pagina > 1
            ? '<a href="' . esc($this->enlace($this->pagina - 1, $param, $filtros)) . '" rel="prev"><span aria-hidden="true">‹</span> Anterior</a>'
            : '<span class="deshabilitado" aria-disabled="true"><span aria-hidden="true">‹</span> Anterior</span>';
        $h .= '<span class="actual" aria-current="page">Página ' . $this->pagina . ' de ' . $this->paginas . '</span>';
        $h .= $this->pagina < $this->paginas
            ? '<a href="' . esc($this->enlace($this->pagina + 1, $param, $filtros)) . '" rel="next">Siguiente <span aria-hidden="true">›</span></a>'
            : '<span class="deshabilitado" aria-disabled="true">Siguiente <span aria-hidden="true">›</span></span>';
        return $h . '</nav></div>';
    }
}
