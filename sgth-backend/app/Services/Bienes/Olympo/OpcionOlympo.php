<?php

namespace App\Services\Bienes\Olympo;

/** Una opción de un filtro de la consulta: una categoría, una ubicación o una unidad de Olympo. */
final readonly class OpcionOlympo
{
    public function __construct(
        public int $id,
        public string $nombre,
    ) {}
}
