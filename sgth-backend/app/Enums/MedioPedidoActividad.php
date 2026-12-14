<?php

namespace App\Enums;

/**
 * Cómo le pidió el Jefe de TIC una actividad relevante al técnico (pedido del
 * 2026-12-14): de palabra, por correo o por memorando. La etiqueta se lee
 * dentro de una frase: «Lo pidió Estupiñán Jefe por correo el 10/12/2026».
 */
enum MedioPedidoActividad: string
{
    case VERBAL    = 'verbal';
    case CORREO    = 'correo';
    case MEMORANDO = 'memorando';

    public function etiqueta(): string
    {
        return match ($this) {
            self::VERBAL    => 'De palabra',
            self::CORREO    => 'Por correo',
            self::MEMORANDO => 'Por memorando',
        };
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
