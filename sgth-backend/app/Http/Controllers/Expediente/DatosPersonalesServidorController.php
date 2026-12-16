<?php

namespace App\Http\Controllers\Expediente;

use App\Http\Controllers\Controller;
use App\Http\Resources\Expediente\DatosPersonalesServidorResource;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\Servidor;
use Illuminate\Http\JsonResponse;

/**
 * La identificación, el contacto y lo de la cabecera de un servidor, sin el
 * resto de la ficha, para «Familia y condición» de Trabajo Social
 * (2026-12-16). Lo protege su permiso en la ruta
 * (`ver-datos-personales-servidor`), no ServidorPolicy: esa abre el
 * expediente entero.
 */
class DatosPersonalesServidorController extends Controller
{
    public function __invoke(int $servidorId): JsonResponse
    {
        $servidor = Servidor::with([
            'provinciaNacimiento',
            'cantonNacimiento',
            // La cabecera, como en `obtenerExpedienteCompleto`: el cargo y la
            // unidad del vínculo, y los del puesto de respaldo.
            'unidadAdministrativa',
            'puesto.cargo',
            'contratoVigente.puesto.cargo',
            'contratoVigente.unidadAdministrativa',
            'fotografiaVigente',
        ])->findOrFail($servidorId);

        return ApiResponse::ok(
            new DatosPersonalesServidorResource($servidor),
            'Datos personales del servidor.',
        );
    }
}
