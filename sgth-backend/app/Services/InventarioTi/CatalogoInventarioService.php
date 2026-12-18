<?php

namespace App\Services\InventarioTi;

use App\Contracts\InventarioTi\CatalogoInventarioServiceInterface;
use App\Enums\CondicionFisicaBien;
use App\Enums\EstadoBien;
use App\Exceptions\ReglaNegocioException;
use App\Models\InventarioTi\BienInformatico;
use App\Models\InventarioTi\ContratoVigencia;
use App\Models\InventarioTi\Marca;
use App\Models\InventarioTi\SubtipoBien;
use App\Models\InventarioTi\TipoBien;
use App\Models\InventarioTi\Ubicacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Los catálogos del inventario (docs/diseno-subsistema-tic.md, 4.2).
 *
 * Hasta la fase 1.1 los tipos, las marcas y los orígenes existían como tablas
 * pero ninguna ruta los creaba: registrar un equipo pedía ids que nadie podía
 * dar de alta.
 *
 * Un registro de catálogo que algún equipo usa no se borra: el equipo se
 * quedaría apuntando a nada en su ficha.
 */
final class CatalogoInventarioService implements CatalogoInventarioServiceInterface
{
    public function __construct(private readonly VidaUtilBien $vidaUtil) {}

    public function paraFormularios(): array
    {
        return [
            'tipos'       => TipoBien::with('subtipos:id,tipo_bien_id,nombre')->orderBy('nombre')->get(['id', 'nombre', 'anios_vida_util', 'ficha']),
            'marcas'      => Marca::orderBy('nombre')->get(['id', 'nombre']),
            'ubicaciones' => Ubicacion::ordenadas()->get(['id', 'sede', 'piso']),
            'contratos'   => ContratoVigencia::orderByDesc('fecha_inicio')->orderBy('proceso')->get(['id', 'proceso', 'fecha_inicio', 'fecha_fin']),
            'estados'     => array_map(fn (EstadoBien $e) => ['valor' => $e->value, 'etiqueta' => $e->etiqueta()], EstadoBien::cases()),
            'condiciones' => array_map(fn (CondicionFisicaBien $c) => ['valor' => $c->value, 'etiqueta' => $c->etiqueta()], CondicionFisicaBien::cases()),
        ];
    }

    public function listarTipos(): Collection
    {
        return TipoBien::with('subtipos')->withCount('bienes')->orderBy('nombre')->get();
    }

    public function listarMarcas(): Collection
    {
        return Marca::withCount('bienes')->orderBy('nombre')->get();
    }

    public function listarUbicaciones(): Collection
    {
        return Ubicacion::withCount('bienes')->ordenadas()->get();
    }

    public function listarContratos(): Collection
    {
        return ContratoVigencia::with(['administrador:id,nombre,apellido,cedula', 'cronograma'])
            ->withCount('bienes')
            ->orderByDesc('fecha_inicio')
            ->orderBy('proceso')
            ->get();
    }

    /**
     * Si cambian los años de vida útil (2026-12-16), sus equipos se recalculan
     * en la misma transacción: el reporte de obsolescencia y el tablero los ven
     * de inmediato, sin editar equipo por equipo.
     */
    public function guardarTipo(?TipoBien $tipo, array $datos): TipoBien
    {
        return DB::transaction(function () use ($tipo, $datos) {
            $tipo = $this->guardar($tipo ?? new TipoBien, $datos);
            if ($tipo->wasChanged('anios_vida_util')) {
                $this->vidaUtil->recalcularDelTipo($tipo);
            }

            return $tipo;
        });
    }

    public function eliminarTipo(TipoBien $tipo): void
    {
        $this->siNoEstaEnUso(BienInformatico::where('tipo_bien_id', $tipo->id)->count(), 'este tipo');

        if ($tipo->subtipos()->exists()) {
            throw new ReglaNegocioException("El tipo «{$tipo->nombre}» tiene subtipos: elimínelos primero.");
        }

        $tipo->delete();
    }

    public function guardarSubtipo(?SubtipoBien $subtipo, array $datos): SubtipoBien
    {
        // Cambiar el tipo de un subtipo en uso dejaría equipos con un subtipo
        // que no es de su tipo.
        if ($subtipo && isset($datos['tipo_bien_id']) && (int) $datos['tipo_bien_id'] !== (int) $subtipo->tipo_bien_id
            && BienInformatico::where('subtipo_bien_id', $subtipo->id)->exists()) {
            throw new ReglaNegocioException("El subtipo «{$subtipo->nombre}» ya está en uso: no puede pasar a otro tipo.");
        }

        return $this->guardar($subtipo ?? new SubtipoBien, $datos);
    }

    public function eliminarSubtipo(SubtipoBien $subtipo): void
    {
        $this->siNoEstaEnUso(BienInformatico::where('subtipo_bien_id', $subtipo->id)->count(), 'este subtipo');
        $subtipo->delete();
    }

    public function guardarMarca(?Marca $marca, array $datos): Marca
    {
        return $this->guardar($marca ?? new Marca, $datos);
    }

    public function eliminarMarca(Marca $marca): void
    {
        $this->siNoEstaEnUso(BienInformatico::where('marca_id', $marca->id)->count(), 'esta marca');
        $marca->delete();
    }

    public function guardarUbicacion(?Ubicacion $ubicacion, array $datos): Ubicacion
    {
        return $this->guardar($ubicacion ?? new Ubicacion, $datos);
    }

    public function eliminarUbicacion(Ubicacion $ubicacion): void
    {
        $this->siNoEstaEnUso(BienInformatico::where('ubicacion_id', $ubicacion->id)->count(), 'esta ubicación');
        $ubicacion->delete();
    }

    /**
     * El contrato con su cronograma. El cronograma llega entero y reemplaza al
     * anterior: son las ventanas de mantenimiento del contrato, no un
     * historial.
     */
    public function guardarContrato(?ContratoVigencia $contrato, array $datos): ContratoVigencia
    {
        return DB::transaction(function () use ($contrato, $datos) {
            $cronograma = $datos['cronograma'] ?? null;
            unset($datos['cronograma']);

            $contrato ??= new ContratoVigencia(['created_by' => auth()->id()]);
            $contrato->fill([...$datos, 'updated_by' => auth()->id()])->save();

            if (is_array($cronograma)) {
                $contrato->cronograma()->delete();
                $contrato->cronograma()->createMany($cronograma);
            }

            return $contrato->load(['administrador:id,nombre,apellido,cedula', 'cronograma'])->loadCount('bienes');
        });
    }

    public function eliminarContrato(ContratoVigencia $contrato): void
    {
        $this->siNoEstaEnUso($contrato->bienes()->count(), 'este contrato');
        $contrato->delete();
    }

    /**
     * El PDF del contrato (2026-12-18), en el disco privado, como los
     * memorandos de custodia y de baja. Reemplazarlo borra el anterior una vez
     * que el nuevo quedó anotado: si la base falla, el viejo sigue sirviendo.
     */
    public function guardarArchivoContrato(ContratoVigencia $contrato, UploadedFile $archivo): ContratoVigencia
    {
        $ruta = $archivo->store("inventario/contratos/{$contrato->id}", 'local')
            ?: throw new ReglaNegocioException('No se pudo guardar el archivo. Inténtelo de nuevo.');
        $anterior = $contrato->archivo_ruta;

        $contrato->update([
            'archivo_ruta'       => $ruta,
            'archivo_nombre'     => $archivo->getClientOriginalName(),
            'archivo_subido_por' => auth()->id(),
            'archivo_subido_en'  => now(),
            'updated_by'         => auth()->id(),
        ]);

        if ($anterior && $anterior !== $ruta) {
            Storage::disk('local')->delete($anterior);
        }

        return $contrato->load(['administrador:id,nombre,apellido,cedula', 'cronograma'])->loadCount('bienes');
    }

    /**
     * @template T of Model
     *
     * @param  T  $modelo
     * @return T
     */
    private function guardar(Model $modelo, array $datos): Model
    {
        $modelo->fill($datos)->save();

        return $modelo;
    }

    private function siNoEstaEnUso(int $equipos, string $que): void
    {
        if ($equipos > 0) {
            throw new ReglaNegocioException(
                "No se puede eliminar: {$equipos} equipo(s) usan {$que}. Cámbielos primero."
            );
        }
    }
}
