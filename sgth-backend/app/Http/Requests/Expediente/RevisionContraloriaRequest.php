<?php

namespace App\Http\Requests\Expediente;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Hasta qué día se informa. No hay fecha de inicio: las anteriores que siguen
 * por informar también entran.
 */
class RevisionContraloriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['hasta' => ['required', 'date_format:Y-m-d']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['hasta' => 'fecha hasta'];
    }
}
