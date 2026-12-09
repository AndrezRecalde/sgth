<?php

namespace App\Models\Expediente;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoEntregaDocumento;
use App\Enums\TipoCertificadoVotacion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * La cédula o la papeleta que un servidor entregó desde el Portal
 * (docs/diseno-actualizacion-documentos-identidad.md, 4.1). No es un
 * documento del expediente: lo es cuando Talento Humano la valida, y entonces
 * `documento_servidor_id` apunta al que se creó.
 *
 * @property array<string, array{ancho?: int, alto?: int, nitidez?: float, advertida?: bool}>|null $medidas_captura
 */
class EntregaDocumento extends Model
{
    use LogsActivity;

    protected $table = 'entregas_documento';

    protected $fillable = [
        'campana_id',
        'servidor_id',
        'tipo_documento',
        'archivo_ruta',
        'archivo_nombre',
        'archivo_mime',
        'reverso_ruta',
        'reverso_nombre',
        'reverso_mime',
        'fecha_vencimiento',
        'tipo_certificado',
        'numero_documento',
        'medidas_captura',
        'estado',
        'registrado_por',
        'resuelto_por',
        'resuelto_en',
        'motivo_rechazo',
        'retirada_en',
        'documento_servidor_id',
        'archivos_borrados_en',
    ];

    /** Las rutas no salen del API: los archivos se piden por su endpoint. */
    protected $hidden = ['archivo_ruta', 'reverso_ruta'];

    protected function casts(): array
    {
        return [
            'tipo_documento'       => DocumentoDeIdentidad::class,
            'estado'               => EstadoEntregaDocumento::class,
            'tipo_certificado'     => TipoCertificadoVotacion::class,
            'fecha_vencimiento'    => 'date',
            'medidas_captura'      => 'array',
            'resuelto_en'          => 'datetime',
            'retirada_en'          => 'datetime',
            'archivos_borrados_en' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['estado', 'resuelto_por', 'motivo_rechazo', 'documento_servidor_id', 'archivos_borrados_en'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /** Llegó como PDF: la guía de captura no lo midió (diseño, 6.3). */
    public function esPdf(): bool
    {
        return $this->archivo_mime === 'application/pdf';
    }

    /** ¿La guía advirtió que alguna foto parecía borrosa y el servidor la envió igual? */
    public function advertidaPorNitidez(): bool
    {
        foreach ($this->medidas_captura ?? [] as $medida) {
            if (! empty($medida['advertida'])) {
                return true;
            }
        }

        return false;
    }

    public function campana(): BelongsTo
    {
        return $this->belongsTo(CampanaDocumentos::class, 'campana_id');
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class);
    }

    /** Con los borrados: una entrega validada sigue diciendo qué dejó. */
    public function documentoServidor(): BelongsTo
    {
        return $this->belongsTo(DocumentoServidor::class)->withTrashed();
    }

    public function resueltoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelto_por');
    }
}
