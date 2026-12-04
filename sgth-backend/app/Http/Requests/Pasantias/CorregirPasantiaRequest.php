<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

/** Los datos de la práctica, mientras está registrada. */
class CorregirPasantiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return CamposPasantia::pasantia();
    }

    public function attributes(): array
    {
        return CamposPasantia::atributosPasantia();
    }

    public function messages(): array
    {
        return CamposPasantia::mensajes();
    }
}
