<?php

namespace App\Http\Resources\InventarioTi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una categoría o una ubicación de Olympo, para los filtros de «Bienes
 * institucionales».
 *
 * @mixin \App\Services\Bienes\Olympo\OpcionOlympo
 */
class OpcionOlympoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'     => $this->id,
            'nombre' => $this->nombre,
        ];
    }
}
