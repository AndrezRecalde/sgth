<?php

namespace App\Http\Requests\Helpdesk;

use App\Enums\TipoSoporte;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registrar una actividad relevante (2026-12-14): qué le pidió el Jefe de TIC
 * al técnico y cuándo, con una referencia opcional (el asunto del correo, el
 * número del memorando). Ya no se pregunta cómo se la pidió (2026-12-14). Si
 * ya la hizo, el día y lo que hizo: un día de este mes, para que caiga en el
 * informe que todavía no se ha entregado.
 *
 * Ya hecha lleva también su tipo de soporte (2026-12-19), como al resolverla.
 * Si es un mantenimiento, el equipo es obligatorio: ahí queda.
 */
final class RegistrarActividadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('registrarActividad', \App\Models\Helpdesk\Ticket::class);
    }

    protected function prepareForValidation(): void
    {
        foreach (['asunto', 'descripcion', 'referencia_pedido', 'solucion'] as $campo) {
            if (is_string($this->input($campo))) {
                $this->merge([$campo => trim($this->input($campo))]);
            }
        }
        $this->merge(['realizada' => $this->boolean('realizada')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $adjuntos = config('helpdesk.adjuntos');
        $hoy = now()->toDateString();

        return [
            'asunto'              => ['required', 'string', 'min:5', 'max:200'],
            'descripcion'         => ['required', 'string', 'min:10', 'max:5000'],
            'referencia_pedido'   => ['nullable', 'string', 'max:150'],
            'pedido_en'           => ['required', 'date', "before_or_equal:{$hoy}"],
            'bien_informatico_id' => [
                Rule::requiredIf(fn () => $this->boolean('realizada') && TipoSoporte::tryFrom((string) $this->input('tipo_soporte'))?->mantenimiento() !== null),
                'nullable', 'integer', Rule::exists('bienes_informaticos', 'id')->whereNull('deleted_at'),
            ],
            'archivo'             => ['nullable', 'file', 'max:' . $adjuntos['max_kb'], 'mimes:' . implode(',', $adjuntos['tipos'])],
            'realizada'           => ['boolean'],
            'realizada_en'        => ['exclude_unless:realizada,true', 'required', 'date', "before_or_equal:{$hoy}",
                'after_or_equal:' . now()->startOfMonth()->toDateString(), 'after_or_equal:pedido_en'],
            'solucion'            => ['exclude_unless:realizada,true', 'required', 'string', 'min:10', 'max:5000'],
            'tipo_soporte'        => ['exclude_unless:realizada,true', 'required', Rule::enum(TipoSoporte::class)->only(TipoSoporte::elegibles())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'asunto.required'               => 'Resuma lo que le pidieron.',
            'descripcion.required'          => 'Cuente qué le pidieron.',
            'pedido_en.before_or_equal'     => 'La fecha del pedido no puede ser futura.',
            'realizada_en.required'         => 'Indique el día en que la realizó.',
            'realizada_en.before_or_equal'  => 'El día en que la realizó no puede ser futuro.',
            'realizada_en.after_or_equal'   => 'Un día de este mes, y no antes del pedido: lo anterior ya va en informes entregados.',
            'solucion.required'             => 'Cuente qué hizo.',
            'tipo_soporte.required'         => 'Elija el tipo de soporte que dio.',
            'bien_informatico_id.required'  => 'Indique el equipo: un mantenimiento queda en su ficha.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'asunto'              => 'asunto',
            'descripcion'         => 'descripción',
            'referencia_pedido'   => 'referencia',
            'pedido_en'           => 'fecha del pedido',
            'bien_informatico_id' => 'equipo',
            'archivo'             => 'archivo adjunto',
            'realizada'           => 'ya realizada',
            'realizada_en'        => 'día en que la realizó',
            'solucion'            => 'lo que hizo',
            'tipo_soporte'        => 'tipo de soporte',
        ];
    }
}
