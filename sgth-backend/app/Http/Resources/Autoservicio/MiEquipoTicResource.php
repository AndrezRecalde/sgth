<?php

namespace App\Http\Resources\Autoservicio;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un equipo del inventario TIC en «Mis bienes» del Portal que no está entre
 * los bienes que Olympo tiene a nombre del servidor.
 *
 * @mixin \App\Services\Bienes\MiEquipoTic
 */
class MiEquipoTicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'asignacion_id'          => $this->asignacionId,
            'bien_informatico_id'    => $this->bienInformaticoId,
            'codigo'                 => $this->codigo,
            'tipo'                   => $this->tipo,
            'marca'                  => $this->marca,
            'modelo'                 => $this->modelo,
            'serie'                  => $this->serie,
            'es_custodio'            => $this->esCustodio,
            'sin_respaldo_en_olympo' => $this->sinRespaldoEnOlympo,
        ];
    }
}
