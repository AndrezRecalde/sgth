<?php

namespace App\Http\Requests\Helpdesk;

use App\Enums\Permiso;
use App\Enums\PrioridadTicket;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Abrir un ticket (fase 3.1). Desde el Portal, a nombre de quien lo abre;
 * TIC lo registra a nombre de otro con `servidor_id` y puede poner la
 * prioridad. Que el equipo sea suyo lo comprueba el servicio.
 *
 * Con un problema frecuente (2026-11-05), la categoría, el asunto, la
 * descripción y el tipo salen de él: solo se manda, si se quiere, un
 * comentario. Sin él, es el formulario libre de siempre.
 *
 * Quien reparte puede registrarlo ya asignado (2026-12-14): con `tecnico_id`,
 * que solo cuenta a nombre de otro.
 *
 * No se elige el tipo: Incidente y Solicitud se quitaron el 2026-12-19, y lo
 * que hizo TIC lo dice el tipo de soporte al resolver. «Es un mantenimiento»,
 * del 2026-12-18, también se quitó ese día (D14).
 */
final class CrearTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        // A nombre de otro, solo quien atiende tickets; ya asignado, solo quien reparte.
        if ($this->filled('servidor_id') && ! $this->user()?->can('registrarANombre', \App\Models\Helpdesk\Ticket::class)) {
            return false;
        }

        return ! ($this->filled('servidor_id') && $this->filled('tecnico_id')) || (bool) $this->user()?->can(Permiso::ASIGNAR_TICKET->value);
    }

    protected function prepareForValidation(): void
    {
        foreach (['asunto', 'descripcion', 'comentario'] as $campo) {
            if (is_string($this->input($campo))) {
                $this->merge([$campo => trim($this->input($campo))]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $adjuntos = config('helpdesk.adjuntos');

        return [
            'servidor_id'         => ['nullable', 'integer', Rule::exists('servidores', 'id')],
            'problema_frecuente_id' => ['nullable', 'integer', Rule::exists('problemas_frecuentes', 'id')->where('activo', true)],
            'comentario'          => ['nullable', 'string', 'max:2000'],
            'categoria_id'        => ['required_without:problema_frecuente_id', 'nullable', 'integer', Rule::exists('categorias_ticket', 'id')->where('activa', true)->whereNull('deleted_at')],
            'prioridad'           => ['nullable', Rule::enum(PrioridadTicket::class)],
            'asunto'              => ['required_without:problema_frecuente_id', 'nullable', 'string', 'min:5', 'max:200'],
            'descripcion'         => ['required_without:problema_frecuente_id', 'nullable', 'string', 'min:10', 'max:5000'],
            'bien_informatico_id' => ['nullable', 'integer', Rule::exists('bienes_informaticos', 'id')->whereNull('deleted_at')],
            'archivo'             => ['nullable', 'file', 'max:' . $adjuntos['max_kb'], 'mimes:' . implode(',', $adjuntos['tipos'])],
            // Ya asignado: un usuario activo que atiende tickets. Sin `servidor_id`
            // (el Portal) no se toma en cuenta.
            'tecnico_id'          => ['exclude_without:servidor_id', 'nullable', 'integer', function (string $campo, mixed $valor, Closure $falla) {
                $tecnico = User::where('activo', true)->find($valor);
                if (! $tecnico || ! $tecnico->can(Permiso::GESTIONAR_TICKETS->value)) {
                    $falla('Elija un técnico activo de la mesa de ayuda.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'problema_frecuente_id.exists' => 'Ese problema ya no se ofrece: elija otro o «Otro problema».',
            'categoria_id.required_without' => 'Elija de qué se trata.',
            'asunto.required_without'       => 'Resuma el problema.',
            'descripcion.required_without'  => 'Cuéntenos qué pasa.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'servidor_id'         => 'servidor',
            'tecnico_id'          => 'técnico',
            'problema_frecuente_id' => 'problema',
            'comentario'          => 'comentario',
            'categoria_id'        => 'categoría',
            'asunto'              => 'asunto',
            'descripcion'         => 'descripción',
            'bien_informatico_id' => 'equipo',
            'archivo'             => 'archivo adjunto',
        ];
    }
}
