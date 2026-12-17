<?php

namespace App\Models\Expediente;

use App\Observers\Expediente\EnfermedadCatastroficaServidorObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[ObservedBy(EnfermedadCatastroficaServidorObserver::class)]
class EnfermedadCatastroficaServidor extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * Quién registró, cambió o borró la enfermedad, y cuándo (2026-12-16).
     * Solo el servidor: el diagnóstico y su código no van a la bitácora, que
     * lee también el Auditor.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['servidor_id']);
    }

    protected $table = 'enfermedades_catastroficas_servidor';

    /** La ruta interna del archivo no tiene por qué llegar al navegador. */
    protected $hidden = ['certificado_ruta'];

    protected $fillable = [
        'servidor_id',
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

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class);
    }
}
