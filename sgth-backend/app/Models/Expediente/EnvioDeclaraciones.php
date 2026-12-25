<?php

namespace App\Models\Expediente;

use App\Models\User;
use App\Services\Expediente\Declaraciones\ArchivoContraloria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Un archivo generado para la Contraloría y las declaraciones que lleva
 * (docs/diseno-declaraciones-juramentadas.md, 4.4). Se generó en `created_at`.
 *
 * Uno descartado se borra de forma lógica y conserva su copia: es la constancia
 * de que ese archivo existió, por si alguien lo llegó a subir.
 */
class EnvioDeclaraciones extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'envios_declaraciones';

    protected $fillable = [
        'desde', 'hasta', 'filas', 'archivo_ruta', 'generado_por',
        'subido_en', 'subido_por', 'nota',
    ];

    protected function casts(): array
    {
        return [
            'desde'     => 'date',
            'hasta'     => 'date',
            'filas'     => 'integer',
            'subido_en' => 'date',
        ];
    }

    public function declaraciones(): HasMany
    {
        return $this->hasMany(DeclaracionJuramentada::class, 'envio_id');
    }

    public function generadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generado_por');
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }

    public function estaSubido(): bool
    {
        return $this->subido_en !== null;
    }

    public function nombreArchivo(): string
    {
        return ArchivoContraloria::nombre($this->desde->toDateString(), $this->hasta->toDateString());
    }

    /**
     * Lo que una declaración dice del envío que la lleva: con esto el
     * formulario avisa de que ya se informó.
     *
     * @return array{id: int, generado_en: string, subido_en: string|null}
     */
    public function enLaDeclaracion(): array
    {
        return [
            'id'          => $this->id,
            'generado_en' => $this->created_at->toDateString(),
            'subido_en'   => $this->subido_en?->toDateString(),
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['desde', 'hasta', 'filas', 'subido_en', 'subido_por', 'nota'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
