<?php

namespace App\Http\Requests\Expediente;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\RegimenLaboral;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Una campaña de documentos, al crearla o cambiarla
 * (docs/diseno-actualizacion-documentos-identidad.md, 4.2 y 7.2): qué pide,
 * a quién y entre qué fechas (D9).
 *
 * Que no abra en el pasado, qué se puede cambiar de una abierta y los cruces
 * con otras campañas (T2) los mira CampanaDocumentosService.
 */
class GuardarCampanaDocumentosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre'              => ['required', 'string', 'max:150'],
            'instrucciones'       => ['nullable', 'string', 'max:2000'],
            'tipos_documento'     => ['required', 'array', 'min:1'],
            'tipos_documento.*'   => ['required', 'distinct', Rule::enum(DocumentoDeIdentidad::class)],
            'alcance'             => ['nullable', 'array:unidades,regimenes'],
            'alcance.unidades'    => ['nullable', 'array'],
            'alcance.unidades.*'  => ['integer', 'distinct', 'exists:unidades_administrativas,id'],
            'alcance.regimenes'   => ['nullable', 'array'],
            'alcance.regimenes.*' => ['distinct', Rule::enum(RegimenLaboral::class)],
            'abre_el'             => ['required', 'date'],
            'cierra_el'           => ['required', 'date', 'after_or_equal:abre_el'],
        ];
    }

    public function messages(): array
    {
        return [
            'tipos_documento.required' => 'Elija al menos un documento: la cédula, la papeleta o las dos.',
            'tipos_documento.min'      => 'Elija al menos un documento: la cédula, la papeleta o las dos.',
            'cierra_el.after_or_equal' => 'La fecha de cierre no puede ser anterior a la de apertura.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nombre'              => 'nombre de la campaña',
            'instrucciones'       => 'instrucciones',
            'tipos_documento'     => 'documentos',
            'tipos_documento.*'   => 'documento',
            'alcance.unidades.*'  => 'unidad',
            'alcance.regimenes.*' => 'régimen',
            'abre_el'             => 'fecha de apertura',
            'cierra_el'           => 'fecha de cierre',
        ];
    }
}
