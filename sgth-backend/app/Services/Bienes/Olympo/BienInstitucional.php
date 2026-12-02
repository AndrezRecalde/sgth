<?php

namespace App\Services\Bienes\Olympo;

/**
 * Un bien de Olympo en la consulta de TIC: lo mismo que ve el servidor en «Mis
 * bienes», más quién lo tiene. El valor es el de compra, como texto con dos
 * decimales.
 */
final readonly class BienInstitucional
{
    public function __construct(
        public int $id,
        public string $codigo,
        public ?string $codigoAnterior,
        public string $nombre,
        public ?string $descripcion,
        public string $categoria,
        public ?string $ubicacion,
        /** AAAA-MM-DD */
        public string $fechaCompra,
        public ?string $valorCompra,
        /** Null si no tiene custodio. */
        public ?CustodioOlympo $custodio,
    ) {}
}
