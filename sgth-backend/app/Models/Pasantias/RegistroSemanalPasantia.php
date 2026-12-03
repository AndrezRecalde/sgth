<?php

namespace App\Models\Pasantias;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Una semana de la hoja de firmas, como la pasa el tutor
 * (docs/diseno-pasantias.md, 6.5). Se corrige hasta que Talento Humano cierra
 * la pasantía.
 *
 * @property Carbon $semana el lunes
 * @property array<string, array{horas: ?float, falta: ?string}> $dias por día ISO
 */
class RegistroSemanalPasantia extends Model
{
    use LogsActivity;

    protected $table = 'pasantia_registros_semanales';

    protected $fillable = [
        'pasantia_id', 'semana', 'dias', 'horas_total', 'dias_asistidos', 'faltas', 'faltas_justificadas',
        'actividades', 'observaciones', 'registrado_por',
    ];

    protected function casts(): array
    {
        return [
            'semana'              => 'date',
            'dias'                => 'array',
            'horas_total'         => 'decimal:2',
            'dias_asistidos'      => 'integer',
            'faltas'              => 'integer',
            'faltas_justificadas' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['dias', 'horas_total', 'actividades'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function pasantia(): BelongsTo
    {
        return $this->belongsTo(Pasantia::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    /** Lo de un día ISO: las horas o la falta, o nada. */
    public function dia(int $dia): array
    {
        $valor = $this->dias[(string) $dia] ?? $this->dias[$dia] ?? [];

        return ['horas' => isset($valor['horas']) ? (float) $valor['horas'] : null, 'falta' => $valor['falta'] ?? null];
    }
}
