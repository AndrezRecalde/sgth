<?php

namespace App\Models\Expediente;

use App\Enums\TipoParentesco;
use App\Observers\Expediente\CargaFamiliarObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[ObservedBy(CargaFamiliarObserver::class)]
class CargaFamiliar extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * Desde el 2026-12-16 las cargas las llevan Talento Humano y Trabajo
     * Social: queda quién registró, cambió, activó o borró cada una, y cuándo.
     * Sin la cédula ni los nombres del familiar: la bitácora la lee también el
     * Auditor, que no ve las cargas. Se registra cada evento, aunque no cambie
     * ninguno de estos campos, para que conste quién tocó la carga.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['servidor_id', 'parentesco', 'estado']);
    }

    protected $table = 'cargas_familiares';

    protected $fillable = [
        'servidor_id',
        'cedula',
        'apellidos',
        'nombres',
        'parentesco',
        'fecha_nacimiento',
        'genero',
        'persona_con_discapacidad',
        'posee_enfermedad_catastrofica',
        'observaciones',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'parentesco'                   => TipoParentesco::class,
            'fecha_nacimiento'             => 'date',
            'persona_con_discapacidad'     => 'boolean',
            'posee_enfermedad_catastrofica' => 'boolean',
            'estado'                        => 'boolean',
        ];
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class);
    }

    public function discapacidades(): HasMany
    {
        return $this->hasMany(DiscapacidadCargaFamiliar::class);
    }

    public function enfermedadesCatastroficas(): HasMany
    {
        return $this->hasMany(EnfermedadCatastroficaCargaFamiliar::class);
    }

    /** Lo que el servidor pidió sobre este familiar desde el Portal. */
    public function solicitudes(): HasMany
    {
        return $this->hasMany(SolicitudCargaFamiliar::class);
    }

    public function scopeActivos(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('estado', true);
    }

    public function historiaClinica(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        // Si quedó más de una, la misma que `HistoriaClinica::delDueno()`.
        return $this->hasOne(
            \App\Models\Dispensario\HistoriaClinica::class,
            'carga_familiar_id'
        )->orderByRaw('cedula_paciente IS NULL')->orderBy('id');
    }
}