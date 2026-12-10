<?php

namespace App\Enums;

/**
 * Dónde está un documento que el servidor entregó desde el Portal
 * (docs/diseno-actualizacion-documentos-identidad.md, 4.3). Los nombres son
 * los de los títulos; «por validar» es lo que espera a Talento Humano.
 */
enum EstadoEntregaDocumento: string
{
    case POR_VALIDAR = 'por_validar';
    case VALIDADA    = 'validada';
    case RECHAZADA   = 'rechazada';
    case RETIRADA    = 'retirada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::POR_VALIDAR => 'Por validar',
            self::VALIDADA    => 'Validada',
            self::RECHAZADA   => 'Rechazada',
            self::RETIRADA    => 'Retirada',
        };
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(fn (self $e) => $e->value, self::cases());
    }
}
