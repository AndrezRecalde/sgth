<?php

namespace App\Http\Requests\Pasantias;

use App\Enums\ResultadoEvaluacionPasantia;
use App\Models\Pasantias\EvaluacionPasantia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** La evaluación final del tutor: cada criterio de 1 a 5 y el resultado (docs/diseno-pasantias.md, 6.6). */
class GuardarEvaluacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $reglas = [
            'criterios'   => ['required', 'array'],
            'resultado'   => ['required', Rule::enum(ResultadoEvaluacionPasantia::class)],
            'fortalezas'  => ['nullable', 'string', 'max:2000'],
            'por_mejorar' => ['nullable', 'string', 'max:2000'],
        ];
        foreach (array_keys(EvaluacionPasantia::CRITERIOS) as $clave) {
            $reglas["criterios.{$clave}"] = ['required', 'integer', 'between:1,5'];
        }

        return $reglas;
    }

    public function attributes(): array
    {
        $atributos = ['resultado' => 'resultado', 'fortalezas' => 'fortalezas', 'por_mejorar' => 'aspectos por mejorar'];
        foreach (EvaluacionPasantia::CRITERIOS as $clave => $etiqueta) {
            $atributos["criterios.{$clave}"] = mb_strtolower($etiqueta);
        }

        return $atributos;
    }
}
