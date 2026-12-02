<?php

namespace App\Http\Resources\InventarioTi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un bien de Olympo en la consulta «Bienes institucionales» de TIC, con su
 * custodio. El valor es el de compra, como texto con dos decimales, igual que
 * los `decimal:2` del resto de la API.
 *
 * @mixin \App\Services\Bienes\Olympo\BienInstitucional
 */
class BienInstitucionalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'codigo'          => $this->codigo,
            'codigo_anterior' => $this->codigoAnterior,
            'nombre'          => $this->nombre,
            'descripcion'     => $this->descripcion,
            'categoria'       => $this->categoria,
            'ubicacion'       => $this->ubicacion,
            'fecha_compra'    => $this->fechaCompra,
            'valor_compra'    => $this->valorCompra,
            'custodio'        => $this->custodio === null ? null : [
                'nombre' => $this->custodio->nombre,
                'cedula' => $this->custodio->cedula,
                'unidad' => $this->custodio->unidad,
                // False si ya no está activo en Olympo y el bien sigue a su nombre.
                'activo' => $this->custodio->activo,
            ],
        ];
    }
}
