<?php

namespace App\Services\Bienes;

use App\Services\Bienes\Olympo\BienOlympo;

/**
 * Un bien que Olympo tiene a nombre del servidor, con lo que hace falta para
 * las acciones de «Mis equipos» cuando el mismo código está en el inventario
 * TIC del SGTH.
 */
final readonly class MiBienACargo
{
    public function __construct(
        public BienOlympo $bien,
        /**
         * El equipo en el inventario TIC, para «Reportar un problema». Null si
         * el código no está entre los equipos que TIC le asignó o que usa.
         */
        public ?int $bienInformaticoId,
        /**
         * La custodia en TIC, para «Ver acta de entrega de TIC». Solo si allí
         * también es su custodio: quien solo usa el equipo no firmó el acta.
         */
        public ?int $asignacionTicId,
    ) {}
}
