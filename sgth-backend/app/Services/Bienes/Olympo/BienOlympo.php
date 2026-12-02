<?php

namespace App\Services\Bienes\Olympo;

/**
 * Un bien de Olympo tal como lo registró Activos Fijos y Bodega.
 *
 * El nombre viene a veces en varias líneas («SILLA PLASTICA» y debajo las
 * medidas): la primera es el nombre y las demás, la descripción. El valor es
 * el de compra, como texto con dos decimales («1578.00»), igual que los
 * `decimal:2` del resto de la API; no es el valor actual del bien.
 */
final readonly class BienOlympo
{
    public function __construct(
        public int $id,
        /** El código institucional, con sus ceros a la izquierda («006679»). */
        public string $codigo,
        public ?string $codigoAnterior,
        public string $nombre,
        public ?string $descripcion,
        public string $categoria,
        public ?string $ubicacion,
        /** AAAA-MM-DD */
        public string $fechaCompra,
        public ?string $valorCompra,
        /**
         * AAAA-MM-DD: el último traspaso aprobado que lo dejó con su custodio
         * actual. Null si llegó a él sin traspaso (con el ingreso del bien).
         */
        public ?string $desde,
        /** El documento de ese traspaso, si se anotó. */
        public ?string $documentoDesde,
    ) {}
}
