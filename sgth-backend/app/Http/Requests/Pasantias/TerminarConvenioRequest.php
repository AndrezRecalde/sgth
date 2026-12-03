<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

/** Dar por terminado un convenio antes de su fin: la fecha y el motivo. */
class TerminarConvenioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function attributes(): array
    {
        return [
            'terminado_en' => 'fecha de terminación',
            'motivo'       => 'motivo de la terminación',
        ];
    }

    public function rules(): array
    {
        $desde = $this->route('convenio')?->vigente_desde?->toDateString();

        return [
            'terminado_en' => ['required', 'date', ...($desde ? ['after_or_equal:'.$desde] : [])],
            'motivo'       => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'terminado_en.after_or_equal' => 'La terminación no puede ser anterior al inicio de la vigencia.',
        ];
    }
}
