<?php

namespace App\Enums;

/**
 * De dónde vienen los estudiantes. Las tres primeras son del sistema de
 * educación superior (LOES, art. 14); el colegio firma convenios de práctica
 * para el bachillerato (LOSEP, art. 59).
 */
enum TipoInstitucionEducativa: string
{
    case UNIVERSIDAD = 'universidad';
    case ESCUELA_POLITECNICA = 'escuela_politecnica';
    case INSTITUTO_SUPERIOR = 'instituto_superior';
    case COLEGIO = 'colegio';

    public function etiqueta(): string
    {
        return match ($this) {
            self::UNIVERSIDAD         => 'Universidad',
            self::ESCUELA_POLITECNICA => 'Escuela politécnica',
            self::INSTITUTO_SUPERIOR  => 'Instituto superior',
            self::COLEGIO             => 'Colegio',
        };
    }
}
