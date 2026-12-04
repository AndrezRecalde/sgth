<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Emitir el certificado o la constancia (docs/diseno-pasantias.md, 6.7). Lo
 * único que se escribe son las actividades ejecutadas: van impresas, así que
 * Talento Humano las revisa antes de emitir.
 */
class EmitirCertificadoPasantiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'actividades' => ['required', 'string', 'min:10', 'max:3000'],
        ];
    }

    public function attributes(): array
    {
        return ['actividades' => 'actividades ejecutadas'];
    }
}
