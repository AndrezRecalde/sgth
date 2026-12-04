<?php

namespace App\Enums;

/**
 * Cómo se autoidentifica el estudiante, para el reporte de equidad que pide la
 * LOSEP (art. 59; docs/diseno-pasantias.md, 6.10). Son las mismas opciones del
 * cuestionario psicosocial (`CuestionarioPsicosocialData`); el expediente del
 * servidor no tiene el dato.
 */
enum AutoidentificacionEtnica: string
{
    case INDIGENA = 'indigena';
    case MESTIZO = 'mestizo';
    case MONTUBIO = 'montubio';
    case AFROECUATORIANO = 'afroecuatoriano';
    case BLANCO = 'blanco';
    case OTRO = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::INDIGENA        => 'Indígena',
            self::MESTIZO         => 'Mestizo/a',
            self::MONTUBIO        => 'Montubio/a',
            self::AFROECUATORIANO => 'Afroecuatoriano/a',
            self::BLANCO          => 'Blanco/a',
            self::OTRO            => 'Otro',
        };
    }
}
