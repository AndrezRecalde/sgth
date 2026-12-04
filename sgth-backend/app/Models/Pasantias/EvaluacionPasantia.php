<?php

namespace App\Models\Pasantias;

use App\Enums\ResultadoEvaluacionPasantia;
use App\Models\Expediente\Servidor;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * La evaluación final del tutor (docs/diseno-pasantias.md, 6.6; D6). Corta,
 * para no duplicar el formato de la institución educativa, que se sube aparte.
 * Sin ella no se cierra la pasantía.
 */
class EvaluacionPasantia extends Model
{
    use LogsActivity;

    /** Los criterios, de 1 a 5. El total se expresa sobre 100. */
    public const CRITERIOS = [
        'puntualidad'    => 'Puntualidad y asistencia',
        'responsabilidad' => 'Responsabilidad',
        'conocimientos'  => 'Conocimientos aplicados',
        'calidad'        => 'Calidad del trabajo',
        'iniciativa'     => 'Iniciativa',
        'equipo'         => 'Trabajo en equipo',
        'trato'          => 'Trato con compañeros y usuarios',
    ];

    protected $table = 'pasantia_evaluaciones';

    protected $fillable = [
        'pasantia_id', 'criterios', 'puntaje', 'resultado', 'fortalezas', 'por_mejorar',
        'evaluador_servidor_id', 'evaluado_por',
    ];

    protected function casts(): array
    {
        return [
            'criterios' => 'array',
            'puntaje'   => 'decimal:1',
            'resultado' => ResultadoEvaluacionPasantia::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['criterios', 'puntaje', 'resultado'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function pasantia(): BelongsTo
    {
        return $this->belongsTo(Pasantia::class);
    }

    public function evaluador(): BelongsTo
    {
        return $this->belongsTo(Servidor::class, 'evaluador_servidor_id');
    }

    public function evaluadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluado_por');
    }

    /** @param array<string, int> $criterios */
    public static function puntajeDe(array $criterios): float
    {
        return round(array_sum($criterios) / (5 * count(self::CRITERIOS)) * 100, 1);
    }
}
