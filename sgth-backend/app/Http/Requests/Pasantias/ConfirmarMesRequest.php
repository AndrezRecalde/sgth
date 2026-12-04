<?php

namespace App\Http\Requests\Pasantias;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirmar un mes de asistencia (docs/diseno-pasantias.md, 6.5): las
 * excepciones por fecha, las actividades del mes y la hoja escaneada. Llega
 * por multipart, así que las excepciones vienen como JSON. Qué día admite qué
 * lo decide `AsistenciaPasantia`, que sabe del horario y de los feriados.
 */
class ConfirmarMesRequest extends FormRequest
{
    public const MAX_KB = 10240;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $excepciones = $this->input('excepciones');
        if (is_string($excepciones)) {
            $this->merge(['excepciones' => json_decode($excepciones, true) ?? []]);
        }
        if ($this->input('actividades') === '') {
            $this->merge(['actividades' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'excepciones'         => ['present', 'array'],
            'excepciones.*'       => ['array'],
            'excepciones.*.horas' => ['nullable', 'numeric'],
            'excepciones.*.falta' => ['nullable', 'in:justificada,injustificada'],
            'actividades'         => ['nullable', 'string', 'max:2000'],
            'archivo'             => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAX_KB],
        ];
    }

    public function attributes(): array
    {
        return [
            'excepciones'         => 'excepciones',
            'excepciones.*.horas' => 'horas',
            'excepciones.*.falta' => 'falta',
            'actividades'         => 'actividades del mes',
            'archivo'             => 'hoja de control',
        ];
    }

    public function messages(): array
    {
        return [
            'archivo.mimes' => 'La hoja tiene que ser un PDF o una imagen (JPG o PNG).',
            'archivo.max'   => 'La hoja no puede pasar de 10 MB.',
        ];
    }
}
