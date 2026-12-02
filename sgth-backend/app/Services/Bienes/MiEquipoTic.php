<?php

namespace App\Services\Bienes;

/**
 * Un equipo del inventario TIC del SGTH que no está entre los bienes que
 * Olympo tiene a nombre del servidor: lo usa sin ser su custodio, o TIC se lo
 * asignó y en Olympo figura a nombre de otra persona o no figura.
 */
final readonly class MiEquipoTic
{
    public function __construct(
        public int $asignacionId,
        public int $bienInformaticoId,
        public ?string $codigo,
        public ?string $tipo,
        public ?string $marca,
        public ?string $modelo,
        public ?string $serie,
        /** Si es el custodio en TIC; si no, solo lo usa. */
        public bool $esCustodio,
        /**
         * TIC se lo asignó, pero Olympo no lo tiene a su nombre: se le pide que
         * lo registre con Activos Fijos y Bodega. Siempre false si no se pudo
         * consultar Olympo, porque entonces no se sabe.
         */
        public bool $sinRespaldoEnOlympo,
    ) {}
}
