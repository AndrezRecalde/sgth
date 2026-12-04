<?php

namespace App\Enums;

/**
 * Lo que se entrega al terminar una pasantía (docs/diseno-pasantias.md, 6.7):
 * el certificado de culminación, con el 80 % de asistencia (D5), o la
 * constancia de las horas cumplidas (D14 y D7).
 */
enum TipoCertificadoPasantia: string
{
    case CERTIFICADO = 'certificado';
    case CONSTANCIA = 'constancia';

    /** El nombre del documento, como va en el título y en la verificación. */
    public function titulo(): string
    {
        return match ($this) {
            self::CERTIFICADO => 'Certificado de culminación',
            self::CONSTANCIA  => 'Constancia de horas cumplidas',
        };
    }
}
