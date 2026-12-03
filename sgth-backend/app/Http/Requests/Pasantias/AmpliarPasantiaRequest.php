<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

class AmpliarPasantiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fecha_fin_prevista' => ['required', 'date'],
            'motivo'             => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['fecha_fin_prevista' => 'nueva fecha de fin', 'motivo' => 'motivo'];
    }
}
