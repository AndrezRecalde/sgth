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
    ) {
    }
}
