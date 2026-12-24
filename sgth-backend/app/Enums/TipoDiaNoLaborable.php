<?php

namespace App\Enums;

/** Por qué un día no es hábil en el calendario de un año. */
enum TipoDiaNoLaborable: string
{
    case NACIONAL   = 'nacional';
    case LOCAL      = 'local';
    case SUSPENSION = 'suspension';

    public function etiqueta(): string
    {
        return match ($this) {
            self::NACIONAL   => 'Nacional',
            self::LOCAL      => 'Local',
            self::SUSPENSION => 'Suspensión de jornada',
        };
    }
}
