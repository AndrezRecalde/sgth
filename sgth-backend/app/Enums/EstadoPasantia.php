<?php

namespace App\Enums;

/**
 * Lo que se guarda de una pasantía (docs/diseno-pasantias.md, 6.3). Mientras
 * está registrada, su situación sale de las fechas: ver `SituacionPasantia`.
 *
 * Una anulada no se borra: queda con quién, cuándo y por qué, como un acto de
 * personal con error.
 */
enum EstadoPasantia: string
{
    case REGISTRADA = 'registrada';
    case FINALIZADA = 'finalizada';
    case TERMINADA = 'terminada';
    case ANULADA = 'anulada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::REGISTRADA => 'Registrada',
            self::FINALIZADA => 'Finalizada',
            self::TERMINADA  => 'Terminada antes de tiempo',
            self::ANULADA    => 'Anulada',
        };
    }
}
