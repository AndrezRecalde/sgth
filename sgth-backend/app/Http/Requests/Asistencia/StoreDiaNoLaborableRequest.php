<?php

namespace App\Http\Requests\Asistencia;

use App\Enums\TipoDiaNoLaborable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registrar un feriado local o una suspensión de la jornada. Los nacionales
 * salen del catálogo. Los días repetidos, el fin de semana y cuándo hace falta
 * la norma los mira `GestionCalendarioService`, que tiene el calendario.
 */
class StoreDiaNoLaborableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Controlado en la ruta
    }

    public function attributes(): array
    {
        return [
            'tipo'      => 'tipo',
            'nombre'    => 'nombre',
            'fecha'     => 'fecha',
            'descanso'  => 'día en que se descansa',
            'se_repite' => 'se repite cada año',
            'norma'     => 'norma',
        ];
    }

    public function rules(): array
    {
        return [
            'tipo'      => ['required', Rule::in([TipoDiaNoLaborable::LOCAL->value, TipoDiaNoLaborable::SUSPENSION->value])],
            'nombre'    => ['required', 'string', 'max:150'],
            'fecha'     => ['required', 'date_format:Y-m-d'],
            'descanso'  => ['nullable', 'required_if:tipo,'.TipoDiaNoLaborable::LOCAL->value, 'date_format:Y-m-d'],
            'se_repite' => ['nullable', 'boolean'],
            'norma'     => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['descanso.required_if' => 'Elija el día en que se descansa.'];
    }
}
