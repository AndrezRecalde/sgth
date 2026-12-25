<?php

namespace App\Http\Resources\Expediente;

use App\Support\NombreDelServidor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una declaración en la pantalla de todos los servidores: lo que se registró y
 * lo que se informará de ella (docs/diseno-declaraciones-juramentadas.md, 4.1).
 *
 * @mixin \App\Services\Expediente\Declaraciones\DeclaracionInformada
 */
class DeclaracionInformadaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $declaracion = $this->declaracion;

        return [
            'id'                       => $declaracion->id,
            'servidor_id'              => $declaracion->servidor_id,
            'servidor'                 => [
                'id'     => $declaracion->servidor->id,
                'nombre' => NombreDelServidor::de($declaracion->servidor),
                'cedula' => $declaracion->servidor->cedula,
            ],
            'tipo_declaracion'         => $declaracion->tipo_declaracion->value,
            'fecha_declaracion'        => $declaracion->fecha_declaracion->toDateString(),
            'codigo_barras'            => $declaracion->codigo_barras,
            'persona_expuesta'         => $declaracion->persona_expuesta,
            // El que eligió Talento Humano; vacío si va el que propone el sistema.
            'contrato_id'              => $declaracion->contrato_id,
            'documento_nombre_archivo' => $declaracion->documento_nombre_archivo,
            // El archivo que la lleva; vacío si sigue por informar.
            'envio'                    => $declaracion->envio?->enLaDeclaracion(),
            // Con qué irá en el archivo. Uno de los dos primeros va vacío.
            'informa'                  => [
                'nombramiento' => $this->linea->nombramiento,
                'contrato'     => $this->linea->contrato,
                'cargo'        => $this->linea->cargo,
            ],
            // Solo en la revisión previa al archivo.
            'avisos'                   => $this->when($this->avisos !== null, $this->avisos),
        ];
    }
}
