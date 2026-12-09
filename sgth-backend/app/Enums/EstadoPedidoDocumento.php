<?php

namespace App\Enums;

/**
 * En qué está un servidor frente a un documento que le pide una campaña
 * (docs/diseno-actualizacion-documentos-identidad.md, 6.2 y 7.2). Se calcula;
 * no se guarda.
 *
 * - Entregado: el expediente tiene ese documento desde que abrió la campaña,
 *   sea porque se validó lo que entregó o porque lo subió Talento Humano
 *   (regla 9).
 * - Por validar: entregó y espera a Talento Humano.
 * - Rechazado: lo último que entregó en la campaña se rechazó.
 * - Pendiente: no entregó nada todavía.
 */
enum EstadoPedidoDocumento: string
{
    case PENDIENTE   = 'pendiente';
    case POR_VALIDAR = 'por_validar';
    case RECHAZADO   = 'rechazado';
    case ENTREGADO   = 'entregado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PENDIENTE   => 'Pendiente',
            self::POR_VALIDAR => 'Por validar',
            self::RECHAZADO   => 'Rechazado',
            self::ENTREGADO   => 'Entregado',
        };
    }

    /** Puede subirlo: no entregó, o se lo rechazaron (D6: mientras siga abierta). */
    public function admiteEntrega(): bool
    {
        return $this === self::PENDIENTE || $this === self::RECHAZADO;
    }
}
