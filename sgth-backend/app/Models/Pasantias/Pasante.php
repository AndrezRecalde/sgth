<?php

namespace App\Models\Pasantias;

use App\Enums\AutoidentificacionEtnica;
use App\Enums\EstadoPasantia;
use App\Enums\TipoDiscapacidad;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Un estudiante que hace o hizo una pasantía en el GADPE, una sola vez por
 * documento (docs/diseno-pasantias.md, 6.4). No es un servidor: la pasantía no
 * crea relación laboral (LOSEP, art. 59), así que no va en `servidores` y no
 * aparece en la Plantilla, la Masa salarial ni las Novedades del mes.
 *
 * Guarda lo justo para el certificado, el contacto y el reporte de equidad;
 * nada de salud (DU4).
 */
class Pasante extends Model
{
    use LogsActivity;

    protected $table = 'pasantes';

    protected $fillable = [
        'tipo_documento', 'numero_documento', 'nombres', 'apellidos', 'genero', 'fecha_nacimiento',
        'correo', 'telefono',
        'contacto_emergencia_nombre', 'contacto_emergencia_parentesco', 'contacto_emergencia_telefono',
        'tiene_discapacidad', 'tipo_discapacidad', 'porcentaje_discapacidad', 'autoidentificacion_etnica',
        'representante_nombre', 'representante_documento', 'representante_parentesco', 'representante_telefono',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento'          => 'date',
            'tiene_discapacidad'        => 'boolean',
            'tipo_discapacidad'         => TipoDiscapacidad::class,
            'porcentaje_discapacidad'   => 'integer',
            'autoidentificacion_etnica' => AutoidentificacionEtnica::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['numero_documento', 'nombres', 'apellidos', 'fecha_nacimiento', 'tiene_discapacidad'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function pasantias(): HasMany
    {
        return $this->hasMany(Pasantia::class);
    }

    /** Apellidos y nombres, como se listan en Talento Humano. */
    public function nombreCompleto(): string
    {
        return trim("{$this->apellidos} {$this->nombres}");
    }

    /** Menor de edad ese día: entonces se guardan los datos de su representante. */
    public function esMenorEn(Carbon|string $fecha): bool
    {
        return $this->fecha_nacimiento->copy()->addYears(18)->gt(Carbon::parse($fecha));
    }

    /**
     * El inicio de su primera pasantía no anulada, sin contar `$sinEsta` (la
     * que se corrige). Desde ese día se mide si hace falta su representante:
     * los datos del estudiante sirven para todas sus pasantías.
     */
    public function primerInicio(?Pasantia $sinEsta = null): ?string
    {
        if (! $this->exists) {
            return null;
        }

        $fecha = $this->pasantias()
            ->where('estado', '!=', EstadoPasantia::ANULADA->value)
            ->when($sinEsta, fn ($q) => $q->whereKeyNot($sinEsta->id))
            ->min('fecha_inicio');

        return $fecha ? Carbon::parse($fecha)->toDateString() : null;
    }
}
