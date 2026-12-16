<?php

namespace App\Http\Controllers\Expediente;

use App\Http\Controllers\Controller;
use App\Http\Resources\Expediente\DatosPersonalesServidorResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\Servidor;
use Illuminate\Http\JsonResponse;

/**
 * La identificación y el contacto de un servidor, sin el resto de la ficha,
 * para «Familia y condición» de Trabajo Social (2026-12-16). Lo protege su
 * permiso en la ruta (`ver-datos-personales-servidor`), no ServidorPolicy:
 * esa abre el expediente entero.
 */
class DatosPersonalesServidorController extends Controller
{
    public function __invoke(int $servidorId): JsonResponse
    {
        $servidor = Servidor::with(['provinciaNacimiento', 'cantonNacimiento'])->findOrFail($servidorId);

        return ApiResponse::ok(
            new DatosPersonalesServidorResource($servidor),
            'Datos personales del servidor.',
        );
    }
}
