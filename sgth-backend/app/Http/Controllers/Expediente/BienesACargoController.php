<?php

namespace App\Http\Controllers\Expediente;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Expediente\Servidor;
use App\Services\Bienes\BienesACargo;
use Illuminate\Http\JsonResponse;

/**
 * Lo que un servidor tiene a su cargo, para el aviso que ve Talento Humano al
 * preparar una cesación (docs/diseno-bienes-olympo.md, 5.3, D8). Es solo un
 * aviso: la acción se registra igual, y los bienes se reciben después, en el
 * paso «Devolución de los bienes» de la salida.
 */
final class BienesACargoController extends Controller
{
    public function __construct(private readonly BienesACargo $aCargo) {}

    /**
     * Cuántos tiene en cada registro. `olympo` es null si Olympo no respondió;
     * sin conexión configurada (`olympo_conectado` false) no se le pregunta.
     * Un equipo en los dos registros se cuenta una vez, como de TIC.
     */
    public function show(Servidor $servidor): JsonResponse
    {
        $tic = $this->aCargo->tic($servidor->id);
        $olympo = $this->aCargo->sinLosDeTic($tic, $this->aCargo->olympo($servidor->cedula));

        return ApiResponse::ok([
            'tic'              => $tic->count(),
            'prestamos'        => $this->aCargo->prestamos($servidor->id)->count(),
            'olympo'           => $olympo === null ? null : count($olympo),
            'olympo_conectado' => $this->aCargo->olympoConfigurado(),
        ], 'Lo que tiene a su cargo.');
    }
}
