<?php

namespace App\Enums;

/**
 * Cómo se traslada el descanso de un feriado (Ley Reformatoria a la LOSEP y al
 * Código del Trabajo, RO Suplemento 906, 20-12-2016). La regla está en
 * `CalendarioDeLey`.
 */
enum TrasladoFeriado: string
{
    /** Se descansa en su fecha: Carnaval y Viernes Santo. */
    case NINGUNO = 'ninguno';

    /** La regla general, y la de los feriados en días continuos. */
    case LEY = 'ley';

    /** Año Nuevo y Navidad: la ley los exceptúa solo entre semana (D3). */
    case SOLO_FIN_DE_SEMANA = 'solo_fin_de_semana';
}
