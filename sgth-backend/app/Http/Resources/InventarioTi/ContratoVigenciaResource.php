<?php

namespace App\Http\Resources\InventarioTi;

use App\Services\Helpdesk\Proveedor\AdministradorDelContrato;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un contrato de vigencia tecnológica, con su cronograma y cuántos equipos
 * cubre. Del archivo dice solo si lo tiene, su nombre y cuándo se subió: el
 * PDF se descarga por su ruta.
 *
 * `aviso_administrador` dice por qué su administrador no recibiría el aviso
 * de un ticket escalado al proveedor (§5): sin él, no se escala a ese contrato.
 *
 * @mixin \App\Models\InventarioTi\ContratoVigencia
 */
class ContratoVigenciaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $hoy = now()->startOfDay();

        return [
            'id'               => $this->id,
            'proceso'          => $this->proceso,
            'tipo_contrato'    => $this->tipo_contrato?->value,
            'tipo_contrato_etiqueta' => $this->tipo_contrato?->etiqueta(),
            'proveedor'        => $this->proveedor,
            'objeto'           => $this->objeto,
            'administrador_id' => $this->administrador_id,
            'aviso_administrador' => app(AdministradorDelContrato::class)->problema($this->resource),
            'fecha_inicio'     => $this->fecha_inicio?->toDateString(),
            'fecha_fin'        => $this->fecha_fin?->toDateString(),
            // Vigente mientras no haya pasado su fin; sin fin, se da por vigente.
            'vigente'          => $this->fecha_fin === null || $this->fecha_fin->greaterThanOrEqualTo($hoy),
            'observaciones'    => $this->observaciones,
            'bienes_count'     => $this->bienes_count ?? null,
            'archivo'          => $this->archivo_ruta ? [
                'nombre'    => $this->archivo_nombre,
                'subido_en' => $this->archivo_subido_en?->toIso8601String(),
            ] : null,
            'administrador'    => $this->whenLoaded('administrador', fn () => $this->administrador ? [
                'id'     => $this->administrador->id,
                'cedula' => $this->administrador->cedula,
                'nombre' => trim("{$this->administrador->apellido} {$this->administrador->nombre}"),
            ] : null),
            'cronograma' => $this->whenLoaded('cronograma', fn () => $this->cronograma->map(fn ($c) => [
                'id'          => $c->id,
                'fecha_desde' => $c->fecha_desde?->toDateString(),
                'fecha_hasta' => $c->fecha_hasta?->toDateString(),
                'descripcion' => $c->descripcion,
            ])->all()),
        ];
    }
}
