<?php

namespace App\Http\Resources\Autoservicio;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un bien a cargo del servidor en «Mis bienes» del Portal, tal como lo tiene
 * Olympo. El valor es el de compra, como texto con dos decimales, igual que
 * los `decimal:2` del resto de la API.
 *
 * `bien_informatico_id` y `asignacion_tic_id` vienen cuando el código está en
 * el inventario TIC: el primero para «Reportar un problema» y el segundo, solo
 * si allí también es su custodio, para el acta de entrega de TIC.
 *
 * @mixin \App\Services\Bienes\MiBienACargo
 */
class MiBienResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->bien->id,
            'codigo'              => $this->bien->codigo,
            'codigo_anterior'     => $this->bien->codigoAnterior,
            'nombre'              => $this->bien->nombre,
            'descripcion'         => $this->bien->descripcion,
            'categoria'           => $this->bien->categoria,
            'ubicacion'           => $this->bien->ubicacion,
            'fecha_compra'        => $this->bien->fechaCompra,
            'valor_compra'        => $this->bien->valorCompra,
            'desde'               => $this->bien->desde,
            'documento_desde'     => $this->bien->documentoDesde,
            'bien_informatico_id' => $this->bienInformaticoId,
            'asignacion_tic_id'   => $this->asignacionTicId,
        ];
    }
}
