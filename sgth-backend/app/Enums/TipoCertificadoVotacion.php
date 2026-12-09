<?php

namespace App\Enums;

/**
 * Lo que se acepta como papeleta de votación (decisión D5 de Talento Humano,
 * 2026-12-09): el certificado de votación, el de exención o el comprobante
 * de pago de la multa. Su número pasa igual a la ficha.
 */
enum TipoCertificadoVotacion: string
{
    case VOTACION = 'votacion';
    case EXENCION = 'exencion';
    case MULTA    = 'multa';

    public function etiqueta(): string
    {
        return match ($this) {
            self::VOTACION => 'Certificado de votación',
            self::EXENCION => 'Certificado de exención',
            self::MULTA    => 'Comprobante de pago de la multa',
        };
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
