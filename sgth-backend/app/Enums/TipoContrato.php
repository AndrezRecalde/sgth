<?php

namespace App\Enums;

/**
 * El procedimiento de contratación pública del que sale un contrato
 * (2026-12-18, pedido de TIC). Son los que TIC usa hoy; si usa otro, como el
 * Catálogo Electrónico o la Menor Cuantía, se suma aquí y en el CHECK de
 * `contratos_vigencia.tipo_contrato`.
 */
enum TipoContrato: string
{
    case SUBASTA_INVERSA_ELECTRONICA = 'subasta_inversa_electronica';
    case INFIMA_CUANTIA = 'infima_cuantia';
    case REGIMEN_ESPECIAL = 'regimen_especial';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SUBASTA_INVERSA_ELECTRONICA => 'Subasta Inversa Electrónica',
            self::INFIMA_CUANTIA              => 'Ínfima Cuantía',
            self::REGIMEN_ESPECIAL            => 'Régimen Especial',
        };
    }
}
