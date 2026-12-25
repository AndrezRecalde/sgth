<?php

namespace App\Http\Requests\Expediente;

use Illuminate\Foundation\Http\FormRequest;

/** El mes de las declaraciones por presentar, `AAAA-MM`. */
class PorPresentarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['mes' => ['required', 'date_format:Y-m']];
    }
}
