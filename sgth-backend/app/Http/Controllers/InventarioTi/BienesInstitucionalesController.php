<?php

namespace App\Http\Controllers\InventarioTi;

use App\Http\Controllers\Controller;
use App\Http\Resources\InventarioTi\BienInstitucionalResource;
use App\Http\Resources\InventarioTi\OpcionOlympoResource;
use App\Http\Resources\InventarioTi\TraspasoOlympoResource;
use App\Http\Responses\ApiResponse;
use App\Models\InventarioTi\BienInformatico;
use App\Services\Bienes\CodigoInstitucional;
use App\Services\Bienes\Olympo\BienesOlympo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Bienes institucionales» (docs/diseno-bienes-olympo.md, 5.2): todos los
 * bienes de Olympo, con su custodio y sus traspasos, para un servidor de TIC
 * con `ver-bienes-institucionales`. Solo se consultan: los bienes se asignan,
 * traspasan y dan de baja en Olympo, que lleva Activos Fijos y Bodega.
 *
 * Si Olympo no responde, bootstrap/app.php contesta 503.
 */
final class BienesInstitucionalesController extends Controller
{
    public function __construct(private readonly BienesOlympo $bienes) {}

    /** Los bienes que cumplen los filtros, por código y de 15 en 15. */
    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'codigo'       => ['nullable', 'string', 'max:50'],
            'servidor'     => ['nullable', 'string', 'max:100'],
            'unidad'       => ['nullable', 'string', 'max:255'],
            'ubicacion_id' => ['nullable', 'integer', 'min:1'],
            'categoria_id' => ['nullable', 'integer', 'min:1'],
            'page'         => ['nullable', 'integer', 'min:1'],
        ]);
        // Fuera de la validación: llega como «true» o «1» según quién lo mande.
        $filtros['sin_custodio'] = $request->boolean('sin_custodio');

        $pagina = $this->bienes->buscar($filtros, (int) ($filtros['page'] ?? 1));

        return ApiResponse::paginadoDe(
            $pagina,
            BienInstitucionalResource::collection($pagina->items()),
            'Los bienes de Olympo.',
        );
    }

    /**
     * Las opciones de los filtros: categorías y ubicaciones por id, y las
     * unidades de los custodios por nombre, como su filtro.
     */
    public function filtros(): JsonResponse
    {
        return ApiResponse::ok([
            'categorias'  => OpcionOlympoResource::collection($this->bienes->categorias()),
            'ubicaciones' => OpcionOlympoResource::collection($this->bienes->ubicaciones()),
            'unidades'    => $this->bienes->unidades(),
        ], 'Las opciones de los filtros.');
    }

    /**
     * Un bien con su unidad y su historial de traspasos. Si el código está en
     * el inventario TIC, `bien_informatico_id` lleva a la ficha del equipo.
     */
    public function show(int $bien): JsonResponse
    {
        $detalle = $this->bienes->detalle($bien);

        if (! $detalle) {
            return ApiResponse::noEncontrado('No encontramos ese bien en Olympo.');
        }

        return ApiResponse::ok([
            'bien'                => new BienInstitucionalResource($detalle->bien),
            'unidad_del_bien'     => $detalle->unidadDelBien,
            'traspasos'           => TraspasoOlympoResource::collection($detalle->traspasos),
            'bien_informatico_id' => $this->equipoTic($detalle->bien->codigo),
        ], 'El bien con su historial de traspasos.');
    }

    /** El equipo del inventario TIC con ese código, sin mirar los ceros a la izquierda. */
    private function equipoTic(string $codigo): ?int
    {
        $id = BienInformatico::query()
            ->whereRaw("coalesce(nullif(ltrim(trim(codigo_institucional), '0'), ''), '0') = ?", [CodigoInstitucional::normalizar($codigo)])
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}
