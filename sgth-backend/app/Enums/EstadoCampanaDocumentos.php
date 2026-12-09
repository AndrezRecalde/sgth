<?php

namespace App\Enums;

/**
 * Dónde está una campaña de documentos (diseño, 4.2). No se guarda: se
 * calcula con las fechas y con `cerrada_en`, así que abrir y cerrar no
 * necesitan tarea programada.
 */
enum EstadoCampanaDocumentos: string
{
    case PROGRAMADA = 'programada';
    case ABIERTA    = 'abierta';
    case CERRADA    = 'cerrada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PROGRAMADA => 'Programada',
            self::ABIERTA    => 'Abierta',
            self::CERRADA    => 'Cerrada',
        };
    }
}
