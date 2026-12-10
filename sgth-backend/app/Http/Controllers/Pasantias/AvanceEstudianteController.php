<?php

namespace App\Http\Controllers\Pasantias;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Pasantias\CertificadoPasantiaService;
use App\Services\Pasantias\EnlaceEstudianteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Lo que abre el enlace personal del estudiante (docs/diseno-pasantias.md,
 * 9.1). Público y sin sesión: el estudiante no tiene cuenta (DU2). Lo protege
 * el código, aleatorio de 40 caracteres, y la ruta va limitada por IP.
 *
 * Un enlace que no existe, que se anuló o que se cambió por otro responde
 * igual: no dice si alguna vez abrió.
 */
class AvanceEstudianteController extends Controller
{
    private const NO_ABRE = 'Este enlace no abre ninguna pasantía. Si se lo dio Talento Humano, pídale uno nuevo.';

    public function __construct(private EnlaceEstudianteService $enlaces)
    {
    }

    public function show(string $codigo): JsonResponse
    {
        $pasantia = $this->enlaces->buscar($codigo);

        return $pasantia
            ? ApiResponse::ok($this->enlaces->avance($pasantia), 'Avance de la pasantía.')
            : ApiResponse::error(self::NO_ABRE, null, 404);
    }

    /** El certificado o la constancia que se le entregó, con lo que decía al emitirse. */
    public function documento(string $codigo, CertificadoPasantiaService $certificados): Response|JsonResponse
    {
        $pasantia = $this->enlaces->buscar($codigo);
        if (! $pasantia) {
            return ApiResponse::error(self::NO_ABRE, null, 404);
        }

        $emision = $this->enlaces->documento($pasantia);
        if (! $emision) {
            return ApiResponse::error('Talento Humano todavía no emite su certificado ni su constancia.', null, 404);
        }

        return response($certificados->pdf($emision), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$certificados->nombreArchivo($emision).'"',
        ]);
    }
}
