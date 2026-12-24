<?php

namespace App\Http\Requests\Expediente;

use Illuminate\Foundation\Http\FormRequest;

/** El rango del archivo para la Contraloría y las filas que se dejan fuera. */
class ArchivoContraloriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'desde'       => ['required', 'date_format:Y-m-d'],
            'hasta'       => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'excluidas'   => ['nullable', 'array'],
            'excluidas.*' => ['integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['desde' => 'fecha desde', 'hasta' => 'fecha hasta', 'excluidas' => 'filas que se dejan fuera'];
    }
}
