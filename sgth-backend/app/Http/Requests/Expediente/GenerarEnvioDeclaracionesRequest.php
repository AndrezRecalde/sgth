<?php

namespace App\Http\Requests\Expediente;

use Illuminate\Foundation\Http\FormRequest;

/**
 * El rango del archivo y las declaraciones que lleva: las que quedaron marcadas
 * en la revisión. Si existen y siguen por informar lo mira el servicio, con
 * ellas bloqueadas; aquí serían tantas consultas como filas.
 */
class GenerarEnvioDeclaracionesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'desde'           => ['required', 'date_format:Y-m-d'],
            'hasta'           => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'declaraciones'   => ['required', 'array', 'min:1'],
            'declaraciones.*' => ['integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['declaraciones.required' => 'Elija al menos una declaración para el archivo.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['desde' => 'fecha desde', 'hasta' => 'fecha hasta'];
    }
}
