<?php

namespace App\Models\Expediente;

use App\Observers\Expediente\CondicionCargaFamiliarObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[ObservedBy(CondicionCargaFamiliarObserver::class)]
class EnfermedadCatastroficaCargaFamiliar extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * Quién registró, cambió o borró la enfermedad, y cuándo (2026-12-16).
     * Solo la carga: el diagnóstico y su código no van a la bitácora, que lee
     * también el Auditor.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['carga_familiar_id']);
    }

    protected $table = 'enfermedades_catastroficas_carga_familiar';

    protected $fillable = [
        'carga_familiar_id',
        'tipo_enfermedad',
        'codigo_cie10',
        'certificado_ruta',
        'certificado_nombre_archivo',
        'fecha_diagnostico',
    ];

    protected function casts(): array
    {
        return [
            'fecha_diagnostico' => 'date',
        ];
    }

    public function cargaFamiliar(): BelongsTo
    {
        return $this->belongsTo(CargaFamiliar::class);
    }
}