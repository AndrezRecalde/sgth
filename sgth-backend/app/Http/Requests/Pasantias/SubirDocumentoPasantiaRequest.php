<?php

namespace App\Http\Requests\Pasantias;

use App\Enums\TipoDocumentoPasantia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubirDocumentoPasantiaRequest extends FormRequest
{
    public const MAX_KB = 10240;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tipo'        => ['required', Rule::enum(TipoDocumentoPasantia::class)],
            'archivo'     => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAX_KB],
            'observacion' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['tipo' => 'tipo de documento', 'archivo' => 'archivo', 'observacion' => 'observación'];
    }

    public function messages(): array
    {
        return [
            'archivo.mimes' => 'El documento tiene que ser un PDF o una imagen (JPG o PNG).',
            'archivo.max'   => 'El archivo no puede pasar de 10 MB.',
        ];
    }
}
