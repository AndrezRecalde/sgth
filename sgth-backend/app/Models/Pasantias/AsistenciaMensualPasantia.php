<?php

namespace App\Models\Pasantias;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Un mes de asistencia confirmado con la hoja de firmas
 * (docs/diseno-pasantias.md, 6.5). Guarda solo las excepciones; los demás días
 * del horario cuentan como asistidos. Se corrige hasta el cierre.
 *
 * `desde` y `hasta` son los días que cubrió la confirmación: si después se
 * amplía el plazo, el mes gana días que nadie confirmó y vuelve a pedirse.
 * Los totales guardados son la foto de lo que se confirmó; el avance se
 * calcula en vivo con el horario y los feriados de hoy (`AsistenciaPasantia`,
 * revisión del #764).
 *
 * @property Carbon $mes el primer día
 * @property Carbon $desde
 * @property Carbon $hasta
 * @property array<string, array{horas: ?float, falta: ?string}> $excepciones por fecha
 */
class AsistenciaMensualPasantia extends Model
{
    use LogsActivity;

    protected $table = 'pasantia_asistencia_mensual';

    protected $fillable = [
        'pasantia_id', 'mes', 'desde', 'hasta', 'excepciones', 'horas_total', 'dias_programados', 'dias_asistidos',
        'faltas_justificadas', 'faltas_injustificadas', 'actividades', 'documento_id', 'confirmado_por',
    ];

    protected function casts(): array
    {
        return [
            'mes'                   => 'date',
            'desde'                 => 'date',
            'hasta'                 => 'date',
            'excepciones'           => 'array',
            'horas_total'           => 'decimal:2',
            'dias_programados'      => 'integer',
            'dias_asistidos'        => 'integer',
            'faltas_justificadas'   => 'integer',
            'faltas_injustificadas' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['desde', 'hasta', 'excepciones', 'horas_total', 'documento_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function pasantia(): BelongsTo
    {
        return $this->belongsTo(Pasantia::class);
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(PasantiaDocumento::class, 'documento_id');
    }

    public function confirmadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmado_por');
    }
}
