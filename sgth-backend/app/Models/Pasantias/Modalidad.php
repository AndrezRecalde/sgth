<?php

namespace App\Models\Pasantias;

use App\Enums\ModalidadPasantia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Una modalidad de pasantía y si la institución la recibe hoy
 * (docs/diseno-pasantias.md, 6.2). Hay una fila por cada valor de
 * `ModalidadPasantia`: la crea la migración, y aquí solo se enciende o apaga.
 * Apagarla no toca las pasantías que ya la tienen.
 */
class Modalidad extends Model
{
    use LogsActivity;

    protected $table = 'modalidades_pasantia';

    protected $fillable = ['activa', 'updated_by'];

    protected function casts(): array
    {
        return [
            'modalidad' => ModalidadPasantia::class,
            'activa'    => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['activa'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /** En el orden del enum, que es el del diseño. */
    public function scopeEnOrden(Builder $query): Builder
    {
        $orden = array_map(fn (ModalidadPasantia $m) => $m->value, ModalidadPasantia::cases());
        $casos = collect($orden)->map(fn (string $valor, int $i) => "WHEN '{$valor}' THEN {$i}")->implode(' ');

        return $query->orderByRaw("CASE modalidad {$casos} ELSE 99 END")->orderBy('id');
    }
}
