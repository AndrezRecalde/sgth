<?php

namespace App\Enums;

/** El resultado de la evaluación final del tutor (docs/diseno-pasantias.md, 6.6). */
enum ResultadoEvaluacionPasantia: string
{
    case FAVORABLE = 'favorable';
    case NO_FAVORABLE = 'no_favorable';

    public function etiqueta(): string
    {
        return match ($this) {
            self::FAVORABLE    => 'Favorable',
            self::NO_FAVORABLE => 'No favorable',
        };
    }
}
