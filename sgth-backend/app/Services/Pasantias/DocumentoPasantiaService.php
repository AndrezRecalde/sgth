<?php

namespace App\Services\Pasantias;

use App\Enums\EstadoPasantia;
use App\Enums\TipoDocumentoPasantia;
use App\Exceptions\ReglaNegocioException;
use App\Models\Pasantias\AsistenciaMensualPasantia;
use App\Models\Pasantias\Pasantia;
use App\Models\Pasantias\PasantiaDocumento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Los archivos de una pasantía, en el disco privado (`pasantias/{documento}/`),
 * como los del Expediente (docs/diseno-pasantias.md, 7.2).
 */
class DocumentoPasantiaService
{
    public const DISCO = 'local';

    /** Se suben mientras no esté anulada: la hoja de control llega al final. */
    public function subir(Pasantia $pasantia, TipoDocumentoPasantia $tipo, UploadedFile $archivo, ?string $observacion, int $userId): PasantiaDocumento
    {
        if ($pasantia->estado === EstadoPasantia::ANULADA) {
            throw new ReglaNegocioException('Esta pasantía está anulada: no se le suben documentos.');
        }

        // Con nombre único: dos «cedula.pdf» no se pisan. El original queda en la base.
        $ruta = $archivo->store("pasantias/{$pasantia->pasante->numero_documento}", self::DISCO);

        if (! $ruta) {
            throw new ReglaNegocioException('No se pudo guardar el archivo. Inténtelo de nuevo.');
        }

        return $pasantia->documentos()->create([
            'tipo'          => $tipo,
            'nombre'        => $archivo->getClientOriginalName(),
            'ruta'          => $ruta,
            'tamanio_bytes' => $archivo->getSize(),
            'mime_type'     => $archivo->getMimeType(),
            'observacion'   => filled($observacion) ? trim($observacion) : null,
            'subido_por'    => $userId,
        ]);
    }

    /** Uno subido por error se quita mientras la pasantía está registrada. */
    public function eliminar(PasantiaDocumento $documento): void
    {
        if (! $documento->pasantia->estaRegistrada()) {
            throw new ReglaNegocioException('La pasantía ya no está registrada: sus documentos no se quitan.');
        }

        $mes = AsistenciaMensualPasantia::where('documento_id', $documento->id)->first();
        if ($mes) {
            throw new ReglaNegocioException('Esta hoja respalda la asistencia de '.AsistenciaPasantia::etiqueta($mes->mes)
                .': para cambiarla, vuelva a confirmar ese mes con la hoja correcta.');
        }

        $documento->delete();
        Storage::disk(self::DISCO)->delete($documento->ruta);
    }
}
