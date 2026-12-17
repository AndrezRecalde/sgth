<?php

namespace App\Models\Expediente;

use App\Enums\TipoDiscapacidad;
use App\Observers\Expediente\DiscapacidadServidorObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[ObservedBy(DiscapacidadServidorObserver::class)]
class DiscapacidadServidor extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /**
     * Quién registró, cambió o borró la discapacidad, y cuándo (2026-12-16).
     * Solo el servidor: el tipo y el porcentaje son datos de salud, y la
     * bitácora la lee también el Auditor.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['servidor_id']);
    }

    protected $table = 'discapacidades_servidor';

    /** La ruta interna del archivo no tiene por qué llegar al navegador. */
    protected $hidden = ['carnet_ruta'];

    protected $fillable = [
        'servidor_id',
        'tipo_discapacidad',
        'porcentaje',
        'numero_carnet_conadis',
        'carnet_ruta',
        'carnet_nombre_archivo',
        'carnet_vencimiento',
    ];

    protected function casts(): array
    {
        return [
            'tipo_discapacidad'  => TipoDiscapacidad::class,
            'porcentaje'         => 'decimal:2',
            'carnet_vencimiento' => 'date',
        ];
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class);
    }
}
