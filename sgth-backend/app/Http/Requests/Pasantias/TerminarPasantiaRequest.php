<?php

namespace App\Http\Requests\Pasantias;

use App\Enums\MotivoTerminacionPasantia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Terminar antes de tiempo: el día que se fue y el motivo (D7). */
class TerminarPasantiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fecha_fin_real' => ['required', 'date'],
            'motivo'         => ['required', Rule::enum(MotivoTerminacionPasantia::class)],
            'detalle'        => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['fecha_fin_real' => 'día que dejó de asistir', 'motivo' => 'motivo', 'detalle' => 'detalle'];
    }
}
