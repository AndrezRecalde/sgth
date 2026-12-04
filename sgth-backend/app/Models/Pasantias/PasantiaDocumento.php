<?php

namespace App\Models\Pasantias;

use App\Enums\TipoDocumentoPasantia;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un archivo de la pasantía, en el disco privado (`pasantias/{documento}/`).
 * Se descarga por la API tras autorizar, como los del Expediente.
 */
class PasantiaDocumento extends Model
{
    protected $table = 'pasantia_documentos';

    protected $fillable = ['pasantia_id', 'tipo', 'nombre', 'ruta', 'tamanio_bytes', 'mime_type', 'observacion', 'subido_por'];

    /** La ruta no sale del API. */
    protected $hidden = ['ruta'];

    protected function casts(): array
    {
        return ['tipo' => TipoDocumentoPasantia::class];
    }

    public function pasantia(): BelongsTo
    {
        return $this->belongsTo(Pasantia::class);
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
