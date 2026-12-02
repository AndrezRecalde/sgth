<?php

namespace App\Services\Bienes\Olympo;

/** Un bien de Olympo con su unidad y su historial de traspasos, del más antiguo al último. */
final readonly class DetalleBienInstitucional
{
    public function __construct(
        public BienInstitucional $bien,
        /** La unidad a la que Olympo asigna el bien, que puede no ser la del custodio. */
        public ?string $unidadDelBien,
        /** @var list<TraspasoOlympo> */
        public array $traspasos,
    ) {}
}
