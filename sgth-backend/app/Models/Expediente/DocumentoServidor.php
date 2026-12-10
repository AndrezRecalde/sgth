<?php

namespace App\Models\Expediente;

use App\Enums\DocumentoDeIdentidad;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;

#[ObservedBy(\App\Observers\DocumentoServidorObserver::class)]
class DocumentoServidor extends Model
{
    use SoftDeletes;

    protected $table = 'documentos_servidor';

    /**
     * Una cédula o una papeleta que ya tiene otra más nueva en el expediente
     * (docs/diseno-actualizacion-documentos-identidad.md, 4.7). No se guarda:
     * la pone `marcarReemplazados` sobre la lista que se va a mostrar (T3).
     */
    public bool $reemplazado = false;

    protected $fillable = [
        'servidor_id',
        'tipo_documento',
        'nombre_archivo',
        'ruta_archivo',
        'tamanio_bytes',
        'mime_type',
        'fecha_vencimiento',
        'descripcion',
        'estado',
        'subido_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha_vencimiento' => 'date',
            'estado'            => 'boolean',
            'tamanio_bytes'     => 'integer',
        ];
    }

    /**
     * Marca las cédulas y papeletas reemplazadas de una lista: de cada tipo, la
     * vigente es la más reciente y el resto quedan como «reemplazada». La
     * anterior no se borra (D8). Solo esos dos tipos: de un título puede haber
     * varios vigentes.
     *
     * @param Collection<int, self> $documentos los de un mismo servidor
     */
    public static function marcarReemplazados(Collection $documentos): void
    {
        foreach (DocumentoDeIdentidad::valores() as $tipo) {
            $documentos
                ->where('tipo_documento', $tipo)
                ->sortByDesc(fn (self $d) => [$d->created_at?->getTimestamp() ?? 0, $d->id])
                ->slice(1)
                ->each(function (self $d) {
                    $d->reemplazado = true;
                });
        }
    }

    public function servidor(): BelongsTo
    {
        return $this->belongsTo(Servidor::class);
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
