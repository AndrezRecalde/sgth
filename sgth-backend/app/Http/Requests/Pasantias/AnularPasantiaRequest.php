<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

class AnularPasantiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['motivo' => ['required', 'string', 'min:5', 'max:500']];
    }

    public function attributes(): array
    {
        return ['motivo' => 'motivo de la anulación'];
    }
}
