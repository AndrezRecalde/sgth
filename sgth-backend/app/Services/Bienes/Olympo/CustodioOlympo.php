<?php

namespace App\Services\Bienes\Olympo;

/** Quien tiene un bien a su cargo en Olympo, con su unidad allá. */
final readonly class CustodioOlympo
{
    public function __construct(
        public string $nombre,
        public ?string $cedula,
        /** La unidad que Olympo le registra, que puede no ser la del bien. */
        public ?string $unidad,
        /**
         * False si ya no está activo en Olympo: salió de la institución y el
         * bien sigue a su nombre.
         */
        public bool $activo,
    ) {}
}
