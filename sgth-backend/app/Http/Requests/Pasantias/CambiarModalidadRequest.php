<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

/** Encender o apagar una modalidad de pasantía. */
class CambiarModalidadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function attributes(): array
    {
        return ['activa' => 'activa'];
    }

    public function rules(): array
    {
        return ['activa' => ['required', 'boolean']];
    }
}
