<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

/** El estudiante y su práctica, en una sola llamada (docs/diseno-pasantias.md, 6.4). */
class RegistrarPasantiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pasante' => ['required', 'array'],
            ...CamposPasantia::pasante('pasante', $this->input('pasante.tipo_documento')),
            ...CamposPasantia::pasantia(),
        ];
    }

    public function attributes(): array
    {
        return [...CamposPasantia::atributosPasante('pasante'), ...CamposPasantia::atributosPasantia()];
    }

    public function messages(): array
    {
        return CamposPasantia::mensajes('pasante');
    }
}
