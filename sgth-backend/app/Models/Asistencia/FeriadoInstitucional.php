<?php

namespace App\Models\Asistencia;

use App\Enums\TrasladoFeriado;
use App\Models\Asistencia\Concerns\CambiaElCalendario;
use Illuminate\Database\Eloquent\Model;

/**
 * El catálogo de los feriados que se repiten cada año
 * (docs/diseno-feriados.md, 6.1): por mes y día, o por los días que los
 * separan de la Pascua. De él sale el calendario propuesto de un año; el que ya
 * está guardado vive en `CalendarioFeriados`.
 */
class FeriadoInstitucional extends Model
{
    use CambiaElCalendario;

    protected $table = 'feriados_institucionales';

    protected $fillable = [
        'mes',
        'dia',
        'dias_desde_pascua',
        'traslado',
        'descripcion',
        'es_nacional',
    ];

    protected function casts(): array
    {
        return [
            'mes'               => 'integer',
            'dia'               => 'integer',
            'dias_desde_pascua' => 'integer',
            'traslado'          => TrasladoFeriado::class,
            'es_nacional'       => 'boolean',
        ];
    }
}
