<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Lo que se le dice a quien puso un fin anterior al inicio.
 *
 * Siete guardas del expediente comprobaban lo mismo y lo contaban con tres
 * frases distintas —«El período termina después de empezar», «La fecha de fin
 * no puede ser anterior a la de inicio», «Las vacaciones terminan después de
 * empezar»—, todas enunciando la regla y ninguna diciendo **qué fechas se
 * pusieron**, que es lo único que hace falta para corregir (hallazgo H8).
 *
 * El caso extremo lo dio la designación del Consejo: el mensaje del período
 * salía en un formulario que no tiene campo de fin, así que hablaba de una
 * fecha que quien leía no podía ni ver.
 */
final class MensajeDeFechas
{
    /**
     * @param  string  $que  cómo se llama lo que se está fechando, con su
     *                       artículo y en minúsculas: «el período», «la licencia», «las
     *                       vacaciones», «el contrato».
     */
    public static function finAntesDelInicio(string $que, CarbonInterface $inicio, CarbonInterface $fin): string
    {
        $desde = $inicio->format('d/m/Y');
        $hasta = $fin->format('d/m/Y');

        if ($fin->isSameDay($inicio)) {
            return Str::ucfirst($que)." empezaría y terminaría el mismo día, el {$desde}: "
                .'tiene que terminar al menos un día después.';
        }

        return "Las fechas están al revés: {$que} empezaría el {$desde} y terminaría el {$hasta}. "
            .'Corrija la fecha de fin, que no puede ser anterior a la de inicio.';
    }

    /**
     * Cuánto va de una fecha a otra, en palabras: «1 mes y 4 días», «3 años».
     *
     * Para los guardas que exigen una antigüedad. Decían la regla —«exige al
     * menos 1 año de servicio»— y no cuánto lleva la persona, que es el dato
     * que falta para entender el rechazo.
     */
    public static function tiempoTranscurrido(CarbonInterface $desde, CarbonInterface $hasta): string
    {
        // Carbon no da lo mismo en los dos sentidos —de marzo a marzo cuenta
        // «11 meses y 3 semanas» hacia adelante y «y 4 semanas» hacia atrás—,
        // así que se ordenan antes de preguntar.
        [$primera, $segunda] = $desde->lessThanOrEqualTo($hasta)
            ? [$desde, $hasta]
            : [$hasta, $desde];

        if ((int) $primera->diffInDays($segunda) === 0) {
            return 'menos de un día';
        }

        return $primera->locale('es')->diffForHumans($segunda, [
            'syntax' => CarbonInterface::DIFF_ABSOLUTE,
            'parts' => 2,
            'join' => ' y ',
        ]);
    }
}
