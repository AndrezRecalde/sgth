<?php

namespace App\Models\Pasantias;

use App\Enums\TipoCertificadoPasantia;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un certificado de culminación o una constancia de horas que se emitió
 * (docs/diseno-pasantias.md, 6.7). Copia el molde del certificado laboral.
 *
 * Sin SoftDeletes: una emisión ocurrió o no ocurrió. Si se borrara, el código
 * impreso en el papel que el estudiante entregó en su institución dejaría de
 * verificar.
 *
 * @property TipoCertificadoPasantia $tipo
 * @property Carbon $emitido_en
 * @property array<string, mixed> $datos
 */
class EmisionCertificadoPasantia extends Model
{
    protected $table = 'emisiones_certificado_pasantia';

    protected $fillable = [
        'codigo', 'pasantia_id', 'tipo', 'emitido_por', 'emitido_en',
        'firmante_nombre', 'firmante_cargo', 'firmante_cedula', 'datos',
    ];

    protected function casts(): array
    {
        return [
            'tipo'       => TipoCertificadoPasantia::class,
            'emitido_en' => 'datetime',
            'datos'      => 'array',
        ];
    }

    /**
     * Dónde se comprueba: la pantalla `/verificar/{codigo}` del frontend, no la
     * API. Es el mismo error que el certificado laboral ya cometió una vez
     * (ver `EmisionCertificadoLaboral::urlVerificacion`).
     */
    public function urlVerificacion(): string
    {
        return rtrim(config('app.frontend_url'), '/').'/verificar/'.$this->codigo;
    }

    public function pasantia(): BelongsTo
    {
        return $this->belongsTo(Pasantia::class);
    }

    public function emitidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'emitido_por');
    }
}
