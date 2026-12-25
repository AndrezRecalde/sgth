<?php

namespace App\Models\Expediente;

use App\Enums\TipoDeclaracion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class DeclaracionJuramentada extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'declaraciones_juramentadas';

    protected $fillable = [
        'servidor_id',
        'contrato_id',
        'fecha_declaracion',
        'codigo_barras',
        'tipo_declaracion',
        'persona_expuesta',
        'documento_ruta',
        'documento_nombre_archivo',
    ];

    protected function casts(): array
    {
        return [
            'tipo_declaracion'  => TipoDeclaracion::class,
            'fecha_declaracion' => 'date',
            'persona_expuesta'  => 'boolean',
        ];
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class);
    }

    /** El vínculo que eligió Talento Humano; sin él manda `VinculoDeLaDeclaracion`. */
    public function contrato(): BelongsTo
    {
        return $this->belongsTo(ContratoServidor::class, 'contrato_id');
    }

    /** El archivo para la Contraloría que la lleva. Vacío: está por informar. */
    public function envio(): BelongsTo
    {
        return $this->belongsTo(EnvioDeclaraciones::class, 'envio_id');
    }

    /** Un código corregido o un tipo cambiado no dejaban rastro hasta el 2026-12-24. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'servidor_id', 'contrato_id', 'fecha_declaracion', 'codigo_barras',
                'tipo_declaracion', 'persona_expuesta', 'documento_nombre_archivo',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
