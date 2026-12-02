<?php

namespace App\Http\Controllers\Autoservicio;

use App\Http\Controllers\Controller;
use App\Http\Resources\Autoservicio\MiBienResource;
use App\Http\Resources\Autoservicio\MiEquipoTicResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\Servidor;
use App\Services\Bienes\MisBienes;
use App\Services\Bienes\MisBienesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Mis bienes» del Portal (docs/diseno-bienes-olympo.md, 5.1): los bienes que
 * Olympo tiene a nombre del servidor y los equipos de TIC que usa. Siempre los
 * propios: la cédula sale del expediente vinculado a la sesión.
 *
 * Si Olympo no responde no es un 503, como en el rol de pago: `a_su_cargo` va
 * en null y los equipos de TIC se siguen mostrando.
 */
final class MisBienesController extends Controller
{
    public function __construct(private readonly MisBienesService $bienes) {}

    public function index(Request $request): JsonResponse
    {
        $servidor = $request->user()->servidor_id
            ? Servidor::find($request->user()->servidor_id, ['id', 'cedula'])
            : null;
        $mis = $servidor ? $this->bienes->de($servidor) : new MisBienes(aSuCargo: [], equiposTic: []);

        return ApiResponse::ok(
            [
                'a_su_cargo'        => $mis->aSuCargo === null ? null : MiBienResource::collection($mis->aSuCargo),
                'olympo_disponible' => $mis->olympoDisponible(),
                'equipos_tic'       => MiEquipoTicResource::collection($mis->equiposTic),
            ],
            match (true) {
                $servidor === null        => 'Su usuario no está vinculado a un expediente.',
                ! $mis->olympoDisponible() => 'No se pudo consultar el sistema financiero (Olympo). Sus equipos de TIC sí se muestran.',
                $mis->aSuCargo === []     => 'No encontramos bienes a su cargo en el registro de Activos Fijos y Bodega.',
                default                   => 'Sus bienes.',
            },
        );
    }
}
