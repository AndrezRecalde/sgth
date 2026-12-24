<?php

namespace App\Models\Asistencia;

use App\Enums\TipoDiaNoLaborable;
use App\Models\Asistencia\Concerns\CambiaElCalendario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Un día no laborable de un año guardado: la fecha del feriado y el día en que
 * se descansa, que es el que no cuenta en los plazos. En la suspensión de la
 * jornada las dos fechas son la misma.
 */
class DiaNoLaborable extends Model
{
    use CambiaElCalendario, LogsActivity;

    protected $table = 'dias_no_laborables';

    protected $fillable = [
        'calendario_id',
        'feriado_id',
        'nombre',
        'tipo',
        'fecha',
        'fecha_descanso',
        'norma',
    ];

    protected function casts(): array
    {
        return [
            'tipo'           => TipoDiaNoLaborable::class,
            'fecha'          => 'date',
            'fecha_descanso' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function calendario(): BelongsTo
    {
        return $this->belongsTo(CalendarioFeriados::class, 'calendario_id');
    }

    /** El feriado del catálogo del que salió; nulo si se registró a mano. */
    public function feriado(): BelongsTo
    {
        return $this->belongsTo(FeriadoInstitucional::class, 'feriado_id');
    }
}
