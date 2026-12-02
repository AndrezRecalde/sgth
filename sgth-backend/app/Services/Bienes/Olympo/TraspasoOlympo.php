<?php

namespace App\Services\Bienes\Olympo;

/**
 * Un traspaso aprobado de un bien: de quién a quién, o a qué ubicación.
 *
 * Un traspaso puede no tener persona de un lado: sale de bodega, vuelve a una
 * ubicación o va a un custodio externo (un contratista, por ejemplo). De los
 * externos no se lee el nombre: solo se sabe que lo son.
 */
final readonly class TraspasoOlympo
{
    public const EXTERNO = 'Custodio externo';

    public function __construct(
        public int $id,
        /** AAAA-MM-DD */
        public string $fecha,
        public ?string $documento,
        /** El custodio anterior, «Custodio externo» o null si no tenía. */
        public ?string $de,
        /** Los custodios nuevos, «Custodio externo» o null si no va a una persona. */
        public ?string $a,
        /** La ubicación a la que va, si se anotó. */
        public ?string $ubicacion,
    ) {}
}
