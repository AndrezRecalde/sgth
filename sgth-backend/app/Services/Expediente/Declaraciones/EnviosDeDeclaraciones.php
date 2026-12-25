<?php

namespace App\Services\Expediente\Declaraciones;

use App\Exceptions\ReglaNegocioException;
use App\Models\Expediente\DeclaracionJuramentada;
use App\Models\Expediente\EnvioDeclaraciones;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Los archivos generados para la Contraloría: qué declaraciones llevó cada uno
 * y si ya se subió (docs/diseno-declaraciones-juramentadas.md, 4.4).
 *
 * El sistema no puede saber si la plataforma lo aceptó: lo marca Talento Humano.
 */
final class EnviosDeDeclaraciones
{
    public const DISCO = 'local';

    private const CARPETA = 'declaraciones/envios';

    /** Quién lo generó y quién lo subió. El nombre sale del servidor de cada usuario. */
    public const AUTORES = [
        'generadoPor:id,usuario_ti,email,servidor_id', 'generadoPor.servidor:id,nombre,apellido',
        'subidoPor:id,usuario_ti,email,servidor_id', 'subidoPor.servidor:id,nombre,apellido',
    ];

    public function __construct(private readonly ArchivoContraloria $archivo) {}

    public function listar(int $porPagina): LengthAwarePaginator
    {
        return EnvioDeclaraciones::query()
            ->with(self::AUTORES)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($porPagina);
    }

    /**
     * Guarda el archivo tal como sale y aparta sus declaraciones, para que no
     * vayan también en otro. Lleva exactamente las que revisó quien lo genera:
     * si alguna cambió mientras tanto, no genera nada.
     *
     * @param  list<int>  $ids
     */
    public function generar(string $desde, string $hasta, array $ids, User $usuario): EnvioDeclaraciones
    {
        $ids = array_values(array_unique($ids));

        return DB::transaction(function () use ($desde, $hasta, $ids, $usuario) {
            // Bloqueadas hasta terminar: con dos personas generando a la vez, la
            // segunda espera y ya no las encuentra libres.
            $libres = DeclaracionJuramentada::query()
                ->whereKey($ids)
                ->whereNull('envio_id')
                ->whereHas('servidor')
                ->whereDate('fecha_declaracion', '<=', $hasta)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            if ($libres->count() !== count($ids)) {
                throw new ReglaNegocioException('Alguna de estas declaraciones ya va en otro archivo o se eliminó mientras las revisaba. La lista se actualizó: revísela y genere el archivo de nuevo.');
            }

            $envio = EnvioDeclaraciones::create([
                'desde' => $desde, 'hasta' => $hasta, 'filas' => $libres->count(),
                'archivo_ruta' => self::CARPETA.'/'.Str::uuid().'.txt',
                'generado_por' => $usuario->id,
            ]);
            DeclaracionJuramentada::whereKey($libres)->update(['envio_id' => $envio->id]);

            // Al final: si no se puede guardar, se deshace lo anterior.
            if (! Storage::disk(self::DISCO)->put($envio->archivo_ruta, $this->archivo->texto($libres))) {
                throw new RuntimeException('No se pudo guardar el archivo para la Contraloría.');
            }

            return $envio;
        });
    }

    /**
     * `$fecha` es el día en que se subió, que puede ser anterior al día en que
     * se generó: así se marca lo que ya se había informado con el sistema
     * anterior.
     */
    public function marcarSubido(int $id, string $fecha, ?string $nota, User $usuario): EnvioDeclaraciones
    {
        return DB::transaction(function () use ($id, $fecha, $nota, $usuario) {
            $envio = $this->bloquear($id);

            if ($envio->estaSubido()) {
                throw new ReglaNegocioException('Este archivo ya está marcado como subido el '.$envio->subido_en->format('d/m/Y').'.');
            }

            $envio->update(['subido_en' => $fecha, 'subido_por' => $usuario->id, 'nota' => $nota]);

            return $envio;
        });
    }

    /** Para quien marcó el que no era: vuelve a «Por subir» y conserva la nota. */
    public function quitarSubido(int $id): EnvioDeclaraciones
    {
        return DB::transaction(function () use ($id) {
            $envio = $this->bloquear($id);
            $envio->update(['subido_en' => null, 'subido_por' => null]);

            return $envio;
        });
    }

    /** El archivo no se usó: sus declaraciones vuelven a estar por informar. */
    public function descartar(int $id): void
    {
        DB::transaction(function () use ($id) {
            $envio = $this->bloquear($id);

            if ($envio->estaSubido()) {
                throw new ReglaNegocioException('Este archivo ya está marcado como subido y no se puede descartar. Si se marcó por error, quite primero esa marca.');
            }

            // También las eliminadas: restaurada, una tiene que volver por informar.
            DeclaracionJuramentada::withTrashed()->where('envio_id', $envio->id)->update(['envio_id' => null]);
            $envio->delete();
        });
    }

    private function bloquear(int $id): EnvioDeclaraciones
    {
        return EnvioDeclaraciones::query()->lockForUpdate()->findOrFail($id);
    }
}
