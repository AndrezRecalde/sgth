<?php

namespace App\Services\Expediente\DocumentosIdentidad;

use App\Contracts\Expediente\ExpedienteServiceInterface;
use App\Enums\DocumentoDeIdentidad;
use App\Enums\EstadoEntregaDocumento;
use App\Enums\EstadoPedidoDocumento;
use App\Exceptions\ReglaNegocioException;
use App\Models\Expediente\DocumentoServidor;
use App\Models\Expediente\EntregaDocumento;
use App\Models\Expediente\Servidor;
use App\Models\User;
use App\Services\Expediente\ExpedienteService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * La cédula y la papeleta que el servidor entrega desde el Portal, y su
 * validación por Talento Humano
 * (docs/diseno-actualizacion-documentos-identidad.md, v2).
 *
 * El servidor entrega; Talento Humano archiva (regla del 2026-09-27). Nada de
 * lo entregado está en el expediente hasta que se valida: entonces se arma el
 * PDF, se crea el documento con el mismo código que usa Talento Humano al
 * subir, y la papeleta deja su número en la ficha.
 */
final class EntregaDocumentoService
{
    private const DISCO = 'local';

    /** Lo rechazado o retirado se guarda esto después del cierre (D8). */
    private const DIAS_CONSERVACION = 30;

    public function __construct(
        private readonly PedidoDeDocumentos $pedidos,
        private readonly ExpedienteServiceInterface $expediente,
        private readonly PdfDeDocumentoIdentidad $pdf,
    ) {}

    // ── El servidor ──────────────────────────────────────────────

    /**
     * Entrega un documento que le pidieron (reglas 1 a 4).
     *
     * @param array<string, mixed> $datos
     */
    public function entregar(User $usuario, array $datos, UploadedFile $archivo, ?UploadedFile $reverso): EntregaDocumento
    {
        $servidor = Servidor::find($usuario->servidor_id)
            ?? throw new ReglaNegocioException('Su cuenta no está vinculada a un expediente: no puede entregar documentos.');
        $documento = DocumentoDeIdentidad::from($datos['tipo_documento']);

        $guardados = [];

        try {
            return DB::transaction(function () use ($usuario, $servidor, $documento, $datos, $archivo, $reverso, &$guardados) {
                // Una a la vez por servidor mientras se comprueba: dos envíos
                // seguidos del mismo formulario no son dos entregas.
                DB::select('SELECT pg_advisory_xact_lock(?)', [crc32("entrega_documento_servidor_{$servidor->id}")]);

                $pedido = $this->pedidos->de($servidor, $documento)
                    ?? throw new ReglaNegocioException("Talento Humano no tiene abierto un pedido de {$documento->enMinuscula()}.");

                match ($pedido->estado) {
                    EstadoPedidoDocumento::ENTREGADO => throw new ReglaNegocioException(
                        "Su {$documento->enMinuscula()} ya consta en su expediente para esta campaña: no hace falta volver a subirla."
                    ),
                    EstadoPedidoDocumento::POR_VALIDAR => throw new ReglaNegocioException($this->yaPorValidar($documento)),
                    default => null,
                };

                $carpeta = "expedientes/{$servidor->cedula}/entregas";
                $guardados[] = $rutaArchivo = $this->guardar($archivo, $carpeta);
                $rutaReverso = null;
                if ($reverso) {
                    $guardados[] = $rutaReverso = $this->guardar($reverso, $carpeta);
                }

                $esCedula = $documento === DocumentoDeIdentidad::CEDULA;
                $esPdf = $archivo->getMimeType() === 'application/pdf';

                try {
                    return EntregaDocumento::create([
                        // Nula en la cédula fuera de campaña (D2).
                        'campana_id'        => $pedido->campana?->id,
                        'servidor_id'       => $servidor->id,
                        'tipo_documento'    => $documento,
                        'archivo_ruta'      => $rutaArchivo,
                        'archivo_nombre'    => $this->nombreOriginal($archivo),
                        'archivo_mime'      => (string) $archivo->getMimeType(),
                        'reverso_ruta'      => $rutaReverso,
                        'reverso_nombre'    => $reverso ? $this->nombreOriginal($reverso) : null,
                        'reverso_mime'      => $reverso?->getMimeType(),
                        'fecha_vencimiento' => $esCedula ? $datos['fecha_vencimiento'] : null,
                        'tipo_certificado'  => $esCedula ? null : $datos['tipo_certificado'],
                        'numero_documento'  => $esCedula ? null : (filled($datos['numero_documento'] ?? null)
                            ? trim((string) $datos['numero_documento']) : null),
                        // Un PDF no pasó por la guía: no hay nada que medir.
                        'medidas_captura'   => $esPdf ? null : $this->medidas($datos['medidas_captura'] ?? null),
                        'estado'            => EstadoEntregaDocumento::POR_VALIDAR,
                        'registrado_por'    => $usuario->id,
                    ])->fresh('campana');
                } catch (UniqueConstraintViolationException) {
                    // Otra entrega del mismo documento entró a la vez; el
                    // índice parcial la frena (regla 3).
                    throw new ReglaNegocioException($this->yaPorValidar($documento));
                }
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISCO)->delete($guardados);
            throw $e;
        }
    }

    /** La retira mientras espera a Talento Humano: es suya, y todavía no es nada. */
    public function retirar(User $usuario, int $entregaId): EntregaDocumento
    {
        return DB::transaction(function () use ($usuario, $entregaId) {
            $entrega = EntregaDocumento::where('servidor_id', $usuario->servidor_id ?? 0)
                ->lockForUpdate()
                ->findOrFail($entregaId);

            if ($entrega->estado !== EstadoEntregaDocumento::POR_VALIDAR) {
                throw new ReglaNegocioException("La entrega está {$this->enMinuscula($entrega->estado)}: ya no se retira.");
            }

            $entrega->forceFill([
                'estado'      => EstadoEntregaDocumento::RETIRADA,
                'retirada_en' => now(),
            ])->save();

            return $entrega->fresh('campana');
        });
    }

    /** Una de las suyas, o 404 (regla 1). */
    public function deLaCuenta(User $usuario, int $entregaId): EntregaDocumento
    {
        return EntregaDocumento::where('servidor_id', $usuario->servidor_id ?? 0)->findOrFail($entregaId);
    }

    /**
     * Las suyas, de la más nueva a la más vieja. Las retiradas no: quedan en
     * la bitácora.
     *
     * @return Collection<int, EntregaDocumento>
     */
    public function delServidor(int $servidorId): Collection
    {
        return EntregaDocumento::with('campana')
            ->where('servidor_id', $servidorId)
            ->where('estado', '!=', EstadoEntregaDocumento::RETIRADA)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Su cédula y su papeleta vigentes en el expediente: la más reciente de
     * cada una (diseño, 6.2).
     *
     * @return list<DocumentoServidor>
     */
    public function vigentes(int $servidorId): array
    {
        $vigentes = [];

        foreach (DocumentoDeIdentidad::cases() as $documento) {
            $vigente = DocumentoServidor::where('servidor_id', $servidorId)
                ->where('tipo_documento', $documento->value)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            if ($vigente) {
                $vigentes[] = $vigente;
            }
        }

        return $vigentes;
    }

    /**
     * Su cédula o su papeleta del expediente, para descargarla desde el
     * Portal. Solo esos dos tipos: el resto del expediente no cambia.
     */
    public function documentoDeLaCuenta(User $usuario, int $documentoId): DocumentoServidor
    {
        return DocumentoServidor::where('servidor_id', $usuario->servidor_id ?? 0)
            ->whereIn('tipo_documento', DocumentoDeIdentidad::valores())
            ->findOrFail($documentoId);
    }

    public function descargarDocumento(DocumentoServidor $documento): StreamedResponse
    {
        if (! Storage::disk(self::DISCO)->exists($documento->ruta_archivo)) {
            throw new ReglaNegocioException('El archivo de este documento no está en el servidor. Consulte con Talento Humano.');
        }

        return Storage::disk(self::DISCO)->download($documento->ruta_archivo, $documento->nombre_archivo);
    }

    // ── Talento Humano ───────────────────────────────────────────

    /**
     * Lo que espera a Talento Humano, de lo más viejo a lo más nuevo.
     *
     * @param array{campana_id?: int|null, tipo_documento?: string|null, unidad_ids?: list<int>|null, servidor_id?: int|null} $filtros
     * @return Collection<int, EntregaDocumento>
     */
    public function porValidar(array $filtros = []): Collection
    {
        return EntregaDocumento::with([
            'servidor:id,cedula,nombre,segundo_nombre,apellido,segundo_apellido,estado_civil,numero_papeleta_votacion,unidad_administrativa_id',
            'servidor.unidadAdministrativa:id,nombre',
            'campana:id,nombre,cierra_el',
        ])
            ->where('estado', EstadoEntregaDocumento::POR_VALIDAR)
            ->when($filtros['campana_id'] ?? null, fn ($q, $id) => $q->where('campana_id', $id))
            ->when($filtros['tipo_documento'] ?? null, fn ($q, $tipo) => $q->where('tipo_documento', $tipo))
            ->when($filtros['unidad_ids'] ?? null, fn ($q, $ids) => $q
                ->whereHas('servidor', fn ($s) => $s->whereIn('unidad_administrativa_id', $ids)))
            // Las de un servidor: el aviso de su expediente (diseño, 7.4).
            ->when($filtros['servidor_id'] ?? null, fn ($q, $id) => $q->where('servidor_id', $id))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * La archiva en el expediente (regla 8): arma el PDF si llegó en fotos,
     * crea el documento, deja el número de la papeleta en la ficha y borra
     * las fotos, que ya no hacen falta (D8).
     */
    public function validar(int $entregaId, User $usuario): EntregaDocumento
    {
        $nueva = null;

        try {
            $entrega = DB::transaction(function () use ($entregaId, $usuario, &$nueva) {
                $entrega = $this->paraResolver($entregaId, $usuario);
                $servidor = Servidor::findOrFail($entrega->servidor_id);
                $esCedula = $entrega->tipo_documento === DocumentoDeIdentidad::CEDULA;

                // Pudo caducar entre la entrega y la revisión (regla 7).
                if ($esCedula && $entrega->fecha_vencimiento->lt(today())) {
                    throw new ReglaNegocioException(
                        'La cédula caducó el '.$entrega->fecha_vencimiento->format('d/m/Y')
                            .', después de entregarla: recházela con el motivo «La cédula está caducada».'
                    );
                }

                [$nueva, $archivo] = $this->guardarEnElExpediente($entrega, $servidor);

                $documento = $this->expediente->archivarDocumento($servidor, [
                    'tipo_documento'    => $entrega->tipo_documento->value,
                    'fecha_vencimiento' => $esCedula ? $entrega->fecha_vencimiento->toDateString() : null,
                    'descripcion'       => $this->descripcion($entrega),
                ], $nueva, $archivo, $usuario->id);

                if (! $esCedula && filled($entrega->numero_documento)) {
                    $servidor->forceFill(['numero_papeleta_votacion' => $entrega->numero_documento])->save();
                }

                $entrega->forceFill([
                    'estado'                => EstadoEntregaDocumento::VALIDADA,
                    'resuelto_por'          => $usuario->id,
                    'resuelto_en'           => now(),
                    'documento_servidor_id' => $documento->id,
                ])->save();

                return $entrega;
            });
        } catch (Throwable $e) {
            if ($nueva) {
                Storage::disk(self::DISCO)->delete($nueva);
            }
            throw $e;
        }

        // Ya están en el expediente: no se guarda dos veces la misma cédula.
        Storage::disk(self::DISCO)->delete(array_filter([$entrega->archivo_ruta, $entrega->reverso_ruta]));
        $entrega->forceFill(['archivos_borrados_en' => now()])->save();

        return $entrega->fresh(['campana', 'servidor']);
    }

    /** La rechaza con el motivo, que el servidor ve en el Portal. */
    public function rechazar(int $entregaId, string $motivo, User $usuario): EntregaDocumento
    {
        return DB::transaction(function () use ($entregaId, $motivo, $usuario) {
            $entrega = $this->paraResolver($entregaId, $usuario);

            $entrega->forceFill([
                'estado'         => EstadoEntregaDocumento::RECHAZADA,
                'motivo_rechazo' => trim($motivo),
                'resuelto_por'   => $usuario->id,
                'resuelto_en'    => now(),
            ])->save();

            return $entrega->fresh(['campana', 'servidor']);
        });
    }

    /**
     * Una cara de la entrega, para verla en pantalla. Queda en la bitácora
     * quién la abrió (T5): es la copia de una cédula.
     */
    public function archivo(EntregaDocumento $entrega, string $cara, User $usuario): StreamedResponse
    {
        if ($entrega->archivos_borrados_en !== null) {
            throw new ReglaNegocioException($entrega->estado === EstadoEntregaDocumento::VALIDADA
                ? 'Esta entrega ya está en el expediente: descárguela desde ahí.'
                : 'Los archivos de esta entrega ya se borraron: se guardan hasta 30 días después del cierre de la campaña.');
        }

        [$ruta, $nombre] = $cara === 'reverso'
            ? [$entrega->reverso_ruta, $entrega->reverso_nombre]
            : [$entrega->archivo_ruta, $entrega->archivo_nombre];

        if (! $ruta || ! Storage::disk(self::DISCO)->exists($ruta)) {
            throw new ReglaNegocioException($cara === 'reverso'
                ? 'Esta entrega no tiene reverso.'
                : 'El archivo de esta entrega no está en el servidor.');
        }

        activity()
            ->performedOn($entrega)
            ->causedBy($usuario)
            ->event('archivo-abierto')
            ->withProperties(['cara' => $cara])
            ->log('Archivo de la entrega abierto');

        return Storage::disk(self::DISCO)->response($ruta, $nombre, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ── Limpieza ─────────────────────────────────────────────────

    /**
     * Borra del disco las fotos de lo rechazado y lo retirado, 30 días después
     * del cierre de su campaña (D8). Queda el registro: quién entregó, cuándo,
     * quién lo rechazó y por qué. Lo validado ya no tiene fotos (se borran al
     * validar) y lo que espera validación no se toca.
     *
     * Sin campaña (la cédula fuera de campaña, D2), cuenta desde que se
     * rechazó o se retiró.
     *
     * Lo corre `sgth:documentos:limpiar-entregas` cada día.
     */
    public function borrarArchivosVencidos(?Carbon $hoy = null): int
    {
        $limite = ($hoy ?? today())->copy()->subDays(self::DIAS_CONSERVACION)->toDateString();
        $borradas = 0;

        EntregaDocumento::whereIn('estado', [EstadoEntregaDocumento::RECHAZADA, EstadoEntregaDocumento::RETIRADA])
            ->whereNull('archivos_borrados_en')
            ->where(fn ($q) => $q
                // El cierre es el de la fecha o, si Talento Humano la cerró
                // antes, ese día.
                ->whereHas('campana', fn ($c) => $c->whereRaw('COALESCE(cerrada_en::date, cierra_el) < ?', [$limite]))
                ->orWhere(fn ($q) => $q
                    ->whereNull('campana_id')
                    ->whereRaw('COALESCE(resuelto_en, retirada_en)::date < ?', [$limite])))
            ->chunkById(200, function ($entregas) use (&$borradas) {
                foreach ($entregas as $entrega) {
                    Storage::disk(self::DISCO)->delete(array_filter([$entrega->archivo_ruta, $entrega->reverso_ruta]));
                    $entrega->forceFill(['archivos_borrados_en' => now()])->save();
                    $borradas++;
                }
            });

        return $borradas;
    }

    // ── Auxiliares ───────────────────────────────────────────────

    /** La por validar, bloqueada, y que no sea de quien resuelve (regla 5). */
    private function paraResolver(int $entregaId, User $usuario): EntregaDocumento
    {
        $entrega = EntregaDocumento::lockForUpdate()->findOrFail($entregaId);

        if ($entrega->estado !== EstadoEntregaDocumento::POR_VALIDAR) {
            throw new ReglaNegocioException(
                "Esta entrega ya está {$this->enMinuscula($entrega->estado)}: solo se valida o se rechaza una por validar."
            );
        }

        if ($usuario->servidor_id !== null && (int) $usuario->servidor_id === (int) $entrega->servidor_id) {
            throw new ReglaNegocioException(
                'No puede validar ni rechazar sus propios documentos: los revisa otra persona de Talento Humano.'
            );
        }

        return $entrega;
    }

    /**
     * El archivo que entra al expediente: el PDF armado con las fotos, o el
     * PDF que subió el servidor tal cual.
     *
     * @return array{0: string, 1: array{nombre: string, tamanio: int, mime: string}}
     */
    private function guardarEnElExpediente(EntregaDocumento $entrega, Servidor $servidor): array
    {
        if (! Storage::disk(self::DISCO)->exists($entrega->archivo_ruta)) {
            throw new ReglaNegocioException('El archivo de esta entrega no está en el servidor: recházela para que la vuelva a subir.');
        }

        $contenido = $entrega->esPdf()
            ? (string) Storage::disk(self::DISCO)->get($entrega->archivo_ruta)
            : $this->pdf->armar($entrega, $servidor);

        $ruta = ExpedienteService::carpetaDeDocumentos($servidor).'/'.Str::uuid().'.pdf';
        if (! Storage::disk(self::DISCO)->put($ruta, $contenido)) {
            throw new ReglaNegocioException('No se pudo guardar el documento en el expediente. Inténtelo de nuevo.');
        }

        $prefijo = $entrega->tipo_documento === DocumentoDeIdentidad::CEDULA ? 'cedula' : 'papeleta-votacion';

        return [$ruta, [
            'nombre'  => "{$prefijo}-{$servidor->cedula}.pdf",
            'tamanio' => strlen($contenido),
            'mime'    => 'application/pdf',
        ]];
    }

    private function descripcion(EntregaDocumento $entrega): string
    {
        $descripcion = 'Entregada desde el Portal el '.$entrega->created_at->format('d/m/Y');

        if ($entrega->tipo_certificado) {
            $descripcion .= '. '.$entrega->tipo_certificado->etiqueta();
        }

        return $descripcion;
    }

    /**
     * Lo que midió la guía, con sus tipos: por FormData todo llega como texto,
     * y así se compara en el piloto (T7).
     *
     * @param array<string, array<string, mixed>>|null $medidas
     * @return array<string, array{ancho: int|null, alto: int|null, nitidez: float|null, advertida: bool}>|null
     */
    private function medidas(?array $medidas): ?array
    {
        if (! $medidas) {
            return null;
        }

        return array_map(fn (array $m) => [
            'ancho'     => isset($m['ancho']) ? (int) $m['ancho'] : null,
            'alto'      => isset($m['alto']) ? (int) $m['alto'] : null,
            'nitidez'   => isset($m['nitidez']) ? round((float) $m['nitidez'], 2) : null,
            'advertida' => filter_var($m['advertida'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ], $medidas);
    }

    private function guardar(UploadedFile $archivo, string $carpeta): string
    {
        $ruta = $archivo->store($carpeta, self::DISCO);

        if (! $ruta) {
            throw new ReglaNegocioException('No se pudo guardar el archivo. Inténtelo de nuevo.');
        }

        return $ruta;
    }

    /** El nombre con que lo subió, recortado a lo que cabe en la columna. */
    private function nombreOriginal(UploadedFile $archivo): string
    {
        return Str::limit($archivo->getClientOriginalName() ?: 'archivo', 250, '');
    }

    private function yaPorValidar(DocumentoDeIdentidad $documento): string
    {
        return "Ya tiene una {$documento->enMinuscula()} por validar. Retírela si quiere cambiarla.";
    }

    private function enMinuscula(EstadoEntregaDocumento $estado): string
    {
        return mb_strtolower($estado->etiqueta());
    }
}
