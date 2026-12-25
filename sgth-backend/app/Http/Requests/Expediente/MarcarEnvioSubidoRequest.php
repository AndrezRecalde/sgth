<?php

namespace App\Http\Requests\Expediente;

use Illuminate\Foundation\Http\FormRequest;

/** Cuándo se subió el archivo a la Contraloría. */
class MarcarEnvioSubidoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subido_en' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'nota'      => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['subido_en.before_or_equal' => 'La fecha en que se subió no puede ser futura.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['subido_en' => 'fecha en que se subió'];
    }
}
