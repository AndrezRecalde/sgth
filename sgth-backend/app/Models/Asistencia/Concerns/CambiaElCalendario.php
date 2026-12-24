<?php

namespace App\Models\Asistencia\Concerns;

use App\Services\Asistencia\Feriados\CalendarioInstitucional;

/**
 * El calendario se lee una vez por petición. Los modelos que lo componen lo
 * hacen leer de nuevo al guardarse o borrarse.
 */
trait CambiaElCalendario
{
    protected static function bootCambiaElCalendario(): void
    {
        static::saved(fn () => app(CalendarioInstitucional::class)->olvidar());
        static::deleted(fn () => app(CalendarioInstitucional::class)->olvidar());
    }
}
