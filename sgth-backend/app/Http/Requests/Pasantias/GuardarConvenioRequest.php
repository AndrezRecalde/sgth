<?php

namespace App\Http\Requests\Pasantias;

use App\Enums\ModalidadPasantia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Un convenio con una institución educativa (docs/diseno-pasantias.md, 6.8):
 * su número, las modalidades que cubre, la vigencia, quién lo administra y el
 * PDF firmado. El número no se repite dentro de la misma institución.
 */
class GuardarConvenioRequest extends FormRequest
{
    public const MAX_KB = 10240;

    public function authorize(): bool
    {
        return true;
    }

    /** Llegan por multipart: los vacíos como cadena vacía, y las listas como `modalidades[]`. */
    protected function prepareForValidation(): void
    {
        foreach (['objeto', 'fecha_suscripcion', 'vigente_hasta', 'administrador_servidor_id', 'observacion'] as $campo) {
            if ($this->input($campo) === '') {
                $this->merge([$campo => null]);
            }
        }
    }

    public function attributes(): array
    {
        return [
            'institucion_educativa_id'  => 'institución educativa',
            'numero'                    => 'número del convenio',
            'objeto'                    => 'objeto del convenio',
            'modalidades'               => 'modalidades que cubre',
            'modalidades.*'             => 'modalidad',
            'fecha_suscripcion'         => 'fecha de suscripción',
            'vigente_desde'             => 'inicio de la vigencia',
            'vigente_hasta'             => 'fin de la vigencia',
            'administrador_servidor_id' => 'administrador del convenio',
            'observacion'               => 'observación',
            'archivo'                   => 'PDF del convenio',
        ];
    }

    public function rules(): array
    {
        $id = $this->route('convenio')?->id;

        return [
            'institucion_educativa_id'  => ['required', 'integer', 'exists:instituciones_educativas,id'],
            'numero'                    => [
                'required', 'string', 'max:100',
                Rule::unique('convenios_institucion_educativa', 'numero')
                    ->where('institucion_educativa_id', $this->input('institucion_educativa_id'))
                    ->ignore($id),
            ],
            'objeto'                    => ['nullable', 'string', 'max:2000'],
            'modalidades'               => ['required', 'array', 'min:1'],
            'modalidades.*'             => ['required', 'distinct', Rule::enum(ModalidadPasantia::class)],
            'fecha_suscripcion'         => ['nullable', 'date', 'before_or_equal:today'],
            'vigente_desde'             => ['required', 'date'],
            'vigente_hasta'             => ['nullable', 'date', 'after_or_equal:vigente_desde'],
            'administrador_servidor_id' => ['nullable', 'integer', 'exists:servidores,id'],
            'observacion'               => ['nullable', 'string', 'max:1000'],
            'archivo'                   => ['nullable', 'file', 'mimes:pdf', 'max:'.self::MAX_KB],
        ];
    }

    public function messages(): array
    {
        return [
            'numero.unique'        => 'Esa institución ya tiene un convenio con ese número.',
            // Una lista vacía no llega a `min`: la detiene `required`.
            'modalidades.required' => 'Marque al menos una modalidad que cubra el convenio.',
            'modalidades.min'      => 'Marque al menos una modalidad que cubra el convenio.',
            'archivo.mimes'        => 'El convenio tiene que ser un PDF.',
            'archivo.max'          => 'El PDF no puede pasar de 10 MB.',
        ];
    }
}
