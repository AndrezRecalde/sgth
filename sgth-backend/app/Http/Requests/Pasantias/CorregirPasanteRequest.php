<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Los datos del estudiante, bajo `pasante` como en el registro: así el
 * formulario es el mismo y cada error cae en su campo. El documento no se
 * recibe: con otro documento es otra persona.
 */
class CorregirPasanteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $reglas = CamposPasantia::pasante('pasante');
        unset($reglas['pasante.tipo_documento'], $reglas['pasante.numero_documento']);

        return ['pasante' => ['required', 'array'], ...$reglas];
    }

    public function attributes(): array
    {
        return CamposPasantia::atributosPasante('pasante');
    }
}
