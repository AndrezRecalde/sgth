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
 * @property Carbon $mes el primer día
 * @property array<string, array{horas: ?float, falta: ?string}> $excepciones por fecha
 */
class AsistenciaMensualPasantia extends Model
{
    use LogsActivity;

    protected $table = 'pasantia_asistencia_mensual';

    protected $fillable = [
        'pasantia_id', 'mes', 'excepciones', 'horas_total', 'dias_programados', 'dias_asistidos',
        'faltas_justificadas', 'faltas_injustificadas', 'actividades', 'documento_id', 'confirmado_por',
    ];

    protected function casts(): array
    {
        return [
            'mes'                   => 'date',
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
            ->logOnly(['excepciones', 'horas_total', 'documento_id'])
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
