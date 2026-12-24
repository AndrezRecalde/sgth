<?php

namespace App\Models\Asistencia;

use App\Models\Asistencia\Concerns\CambiaElCalendario;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * El calendario guardado de un año (docs/diseno-feriados.md, 6.1). Mientras un
 * año no está guardado, los plazos usan el que propone la ley. Desde que se
 * guarda, cambiar el catálogo no lo altera.
 */
class CalendarioFeriados extends Model
{
    use CambiaElCalendario, LogsActivity;

    protected $table = 'calendarios_feriados';

    protected $fillable = ['anio', 'norma', 'confirmado_por', 'confirmado_en'];

    protected function casts(): array
    {
        return [
            'anio'          => 'integer',
            'confirmado_en' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function dias(): HasMany
    {
        return $this->hasMany(DiaNoLaborable::class, 'calendario_id')->orderBy('fecha_descanso')->orderBy('id');
    }

    public function confirmadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmado_por');
    }
}
