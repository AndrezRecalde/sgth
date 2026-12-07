<?php

namespace App\Enums;

enum TipoSubrogacion: string
{
    case SUBROGACION = 'subrogacion';
    case ENCARGO     = 'encargo';

    public function etiqueta(): string
    {
        return match($this) {
            self::SUBROGACION => 'Subrogación',
            self::ENCARGO     => 'Encargo',
        };
    }

    /** «la subrogación» o «el encargo», para decirlo dentro de una frase. */
    public function conArticulo(): string
    {
        return match($this) {
            self::SUBROGACION => 'la subrogación',
            self::ENCARGO     => 'el encargo',
        };
    }
}
