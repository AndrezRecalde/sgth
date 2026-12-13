<?php

namespace App\Http\Requests\InventarioTi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Generar la solicitud a bodega (fase 5.4c), siempre desde un ticket
 * (2026-12-12): el servidor y el equipo salen de él. Hasta 25 renglones, como
 * el formulario de hoy.
 */
final class StoreSolicitudBodegaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // El acceso lo resuelve el permiso de la ruta.
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('motivo'))) {
            $this->merge(['motivo' => trim($this->input('motivo'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Desde el 2026-12-12 solo desde un ticket: el servidor sale de él.
            'ticket_id'             => ['required', 'integer', Rule::exists('tickets', 'id')->whereNull('deleted_at')],
            'bien_informatico_id'   => ['nullable', 'integer', Rule::exists('bienes_informaticos', 'id')->whereNull('deleted_at')],
            'fecha'                 => ['nullable', 'date', 'before_or_equal:today'],
            'motivo'                => ['required', 'string', 'min:5', 'max:500'],
            'items'                 => ['required', 'array', 'min:1', 'max:25'],
            'items.*.consumible_id' => ['required', 'integer', Rule::exists('consumibles', 'id')],
            'items.*.cantidad'      => ['required', 'integer', 'min:1', 'max:999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['ticket_id.required' => 'La solicitud a bodega sale de un ticket «Consumibles»: un pedido por teléfono o en persona se registra primero como ticket.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'ticket_id'             => 'ticket',
            'bien_informatico_id'   => 'equipo',
            'motivo'                => 'para qué es',
            'items'                 => 'consumibles',
            'items.*.consumible_id' => 'consumible',
            'items.*.cantidad'      => 'cantidad',
        ];
    }
}
