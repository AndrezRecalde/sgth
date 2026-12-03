<?php

namespace App\Http\Controllers\Autoservicio;

use App\Http\Controllers\Controller;
use App\Http\Resources\Autoservicio\CumpleaneroResource;
use App\Http\Responses\ApiResponse;
use App\Services\Autoservicio\CumpleanosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Los cumpleaños de hoy en el inicio del Portal (2026-12-02): quiénes cumplen
 * años en la institución y, si es el suyo, la felicitación.
 *
 * «Hoy» es el de Ecuador (la zona horaria de la aplicación), no el del
 * navegador: así el Portal felicita a todos el mismo día.
 */
final class CumpleanosController extends Controller
{
    public function __construct(private readonly CumpleanosService $cumpleanos) {}

    public function index(Request $request): JsonResponse
    {
        $hoy = today();
        $cumpleaneros = $this->cumpleanos->de($hoy);
        $servidorId = $request->user()->servidor_id;

        return ApiResponse::ok(
            [
                'fecha'            => $hoy->toDateString(),
                /** @var bool */
                'es_mi_cumpleanos' => $servidorId !== null && $cumpleaneros->contains('id', $servidorId),
                'cumpleaneros'     => CumpleaneroResource::collection($cumpleaneros),
            ],
            $cumpleaneros->isEmpty() ? 'Hoy nadie cumple años en la institución.' : 'Los cumpleaños de hoy.',
        );
    }
}
