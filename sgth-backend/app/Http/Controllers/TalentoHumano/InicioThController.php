<?php

namespace App\Http\Controllers\TalentoHumano;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\TalentoHumano\Inicio\TableroThService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * El Inicio de Talento Humano (docs/diseno-inicio-talento-humano.md, 4.4):
 * lo que espera en las bandejas, lo que vence en 30 días, la plantilla, la
 * asistencia del mes y los procesos en curso, cada bloque con su permiso.
 */
final class InicioThController extends Controller
{
    public function __construct(private readonly TableroThService $tablero) {}

    public function __invoke(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->tablero->para($request->user()), 'Inicio de Talento Humano.');
    }
}
