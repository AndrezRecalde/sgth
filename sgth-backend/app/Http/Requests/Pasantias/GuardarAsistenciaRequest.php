<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Una o varias semanas de la hoja de firmas (docs/diseno-pasantias.md, 6.5).
 * Aquí va la forma; qué día lleva horas o falta lo decide `AsistenciaPasantia`,
 * que sabe del horario y de los feriados.
 */
class GuardarAsistenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'semanas'                 => ['required', 'array', 'min:1', 'max:30'],
            'semanas.*.semana'        => ['required', 'date'],
            'semanas.*.dias'          => ['required', 'array'],
            'semanas.*.dias.*.horas'  => ['nullable', 'numeric'],
            'semanas.*.dias.*.falta'  => ['nullable', 'in:justificada,injustificada'],
            'semanas.*.actividades'   => ['nullable', 'string', 'max:2000'],
            'semanas.*.observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'semanas'                 => 'semanas',
            'semanas.*.semana'        => 'semana',
            'semanas.*.dias.*.horas'  => 'horas',
            'semanas.*.dias.*.falta'  => 'falta',
            'semanas.*.actividades'   => 'actividades de la semana',
            'semanas.*.observaciones' => 'observaciones',
        ];
    }
}
