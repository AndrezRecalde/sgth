<?php

namespace App\Services\Asistencia\Feriados;

use App\Enums\TipoDiaNoLaborable;
use Carbon\CarbonImmutable;

/** Un día no laborable de un año, propuesto por la ley o ya guardado. */
final readonly class DiaDeDescanso
{
    public function __construct(
        public string $nombre,
        public TipoDiaNoLaborable $tipo,
        public CarbonImmutable $fecha,
        public CarbonImmutable $descanso,
        public ?int $feriadoId = null,
        public ?string $norma = null,
        /** En `dias_no_laborables`; nulo mientras el año es una propuesta. */
        public ?int $id = null,
    ) {
    }

    /**
     * Cómo se nombra el día en el API. Los que salen del catálogo, por su
     * feriado: así es el mismo antes y después de guardarse el año.
     */
    public function clave(): string
    {
        return $this->feriadoId !== null ? "f{$this->feriadoId}" : "d{$this->id}";
    }
}
