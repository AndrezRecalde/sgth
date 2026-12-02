<?php

namespace App\Services\Bienes;

/** Lo que ve el servidor en «Mis bienes» del Portal. */
final readonly class MisBienes
{
    public function __construct(
        /**
         * Lo que Olympo tiene a su nombre, por código. Null si Olympo no
         * respondió: no es lo mismo que no tener bienes.
         *
         * @var list<MiBienACargo>|null
         */
        public ?array $aSuCargo,
        /**
         * Los equipos de TIC que no están en `aSuCargo`. Si Olympo no
         * respondió, todos los que TIC le asignó o que usa.
         *
         * @var list<MiEquipoTic>
         */
        public array $equiposTic,
    ) {}

    public function olympoDisponible(): bool
    {
        return $this->aSuCargo !== null;
    }
}
