<?php

namespace App\Http\Controllers\InventarioTi;

use App\Exports\BienesInstitucionalesExport;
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
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
        $numero = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1']])['page'] ?? 1);
        $pagina = $this->bienes->buscar($this->filtrosDe($request), $numero);

        return ApiResponse::paginadoDe(
            $pagina,
            BienInstitucionalResource::collection($pagina->items()),
            'Los bienes de Olympo.',
        );
    }

    /**
     * Lo filtrado, sin paginar, en Excel (D6). Debajo del título dice qué
     * filtros se usaron, cuántos bienes son y cuándo se generó: impreso o
     * reenviado, el archivo tiene que decir de qué es.
     */
    public function excel(Request $request): BinaryFileResponse
    {
        $filtros = $this->filtrosDe($request);
        $bienes = $this->bienes->todos($filtros);
        $cuantos = count($bienes) === 1 ? '1 bien' : count($bienes).' bienes';

        return Excel::download(
            new BienesInstitucionalesExport(
                subtitulo: implode(' · ', [
                    'Registro de Activos Fijos y Bodega',
                    $this->describir($filtros),
                    $cuantos,
                    'Generado el '.now()->format('d/m/Y H:i'),
                ]),
                bienes: $bienes,
            ),
            'bienes-institucionales_'.now()->format('Y-m-d').'.xlsx',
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

    /**
     * Los filtros de la consulta, los mismos para la tabla y para el Excel.
     *
     * @return array{codigo?: ?string, servidor?: ?string, unidad?: ?string, ubicacion_id?: ?int, categoria_id?: ?int, sin_custodio: bool}
     */
    private function filtrosDe(Request $request): array
    {
        $filtros = $request->validate([
            'codigo'       => ['nullable', 'string', 'max:50'],
            'servidor'     => ['nullable', 'string', 'max:100'],
            'unidad'       => ['nullable', 'string', 'max:255'],
            'ubicacion_id' => ['nullable', 'integer', 'min:1'],
            'categoria_id' => ['nullable', 'integer', 'min:1'],
        ]);
        // Fuera de la validación: llega como «true» o «1» según quién lo mande.
        $filtros['sin_custodio'] = $request->boolean('sin_custodio');

        return $filtros;
    }

    /**
     * Los filtros en palabras, para el subtítulo del Excel: «Unidad del
     * custodio: CONTABILIDAD · Sin custodio». La categoría y la ubicación
     * llegan por id y se escriben por su nombre.
     */
    private function describir(array $filtros): string
    {
        $nombreDe = fn (array $opciones, int $id): string => collect($opciones)->firstWhere('id', $id)?->nombre ?? "n.º {$id}";

        $partes = array_filter([
            filled($filtros['codigo'] ?? null) ? "Código: {$filtros['codigo']}" : null,
            filled($filtros['servidor'] ?? null) ? "Custodio: {$filtros['servidor']}" : null,
            filled($filtros['unidad'] ?? null) ? "Unidad del custodio: {$filtros['unidad']}" : null,
            filled($filtros['ubicacion_id'] ?? null) ? 'Ubicación: '.$nombreDe($this->bienes->ubicaciones(), (int) $filtros['ubicacion_id']) : null,
            filled($filtros['categoria_id'] ?? null) ? 'Categoría: '.$nombreDe($this->bienes->categorias(), (int) $filtros['categoria_id']) : null,
            $filtros['sin_custodio'] ? 'Sin custodio' : null,
        ]);

        return $partes === [] ? 'Todos los bienes vigentes' : implode(' · ', $partes);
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
