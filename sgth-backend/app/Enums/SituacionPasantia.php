<?php

namespace App\Enums;

/**
 * En qué punto está una pasantía (docs/diseno-pasantias.md, 6.3). No se
 * guarda: la de una registrada sale de las fechas, y las demás son su estado.
 */
enum SituacionPasantia: string
{
    case POR_INICIAR = 'por_iniciar';
    case EN_CURSO = 'en_curso';
    /** Pasó la fecha de fin y falta la evaluación o el cierre. */
    case POR_CERRAR = 'por_cerrar';
    case FINALIZADA = 'finalizada';
    case TERMINADA = 'terminada';
    case ANULADA = 'anulada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::POR_INICIAR => 'Por iniciar',
            self::EN_CURSO    => 'En curso',
            self::POR_CERRAR  => 'Por cerrar',
            self::FINALIZADA  => 'Finalizada',
            self::TERMINADA   => 'Terminada antes de tiempo',
            self::ANULADA     => 'Anulada',
        };
    }

    /** Las tres que salen de las fechas de una registrada. */
    public function esDeRegistrada(): bool
    {
        return in_array($this, [self::POR_INICIAR, self::EN_CURSO, self::POR_CERRAR], true);
    }
}
