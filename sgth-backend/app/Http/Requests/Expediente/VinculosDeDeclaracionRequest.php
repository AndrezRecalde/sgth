<?php

namespace App\Http\Requests\Expediente;

use App\Enums\TipoDeclaracion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** El tipo y la fecha con que el sistema propone el vínculo de una declaración. */
class VinculosDeDeclaracionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tipo_declaracion'  => ['required', Rule::enum(TipoDeclaracion::class)],
            'fecha_declaracion' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function tipo(): TipoDeclaracion
    {
        return TipoDeclaracion::from($this->validated('tipo_declaracion'));
    }
}
