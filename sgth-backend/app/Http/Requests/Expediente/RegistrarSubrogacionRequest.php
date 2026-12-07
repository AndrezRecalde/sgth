<?php

namespace App\Http\Requests\Expediente;

use App\Enums\TipoAusenciaTitular;
use App\Enums\TipoSubrogacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

/**
 * Datos de una subrogación o encargo nuevos.
 *
 * Sale del controlador, donde vivía como un `$request->validate()` con el
 * comentario «Aquí validamos básico».
 *
 * El `motivo` no se pide: desde la fase 5.2 la subrogación lo toma de la
 * ausencia del titular, y el encargo es siempre por vacante. Hasta el
 * 2026-12-07 se aceptaba igual, y el encargo guardaba el que trajera la
 * petición —«vacaciones», por ejemplo—; ahora `validated()` lo descarta.
 *
 * Las reglas de negocio —quién puede ser titular, traslapes, la figura que
 * corresponde según el puesto— siguen en SubrogacionService: dependen del
 * estado de la base, no del formato de la petición.
 */
class RegistrarSubrogacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La autorización la resuelve el controlador contra SubrogacionPolicy.
        return true;
    }

    public function rules(): array
    {
        return [
            'tipo'                     => ['required', new Enum(TipoSubrogacion::class)],
            'servidor_subrogante_id'   => ['required', 'integer', 'exists:servidores,id'],
            'servidor_subrogado_id'    => ['nullable', 'integer', 'exists:servidores,id'],
            'unidad_administrativa_id' => ['required', 'integer', 'exists:unidades_administrativas,id'],
            'puesto_subrogado_id'      => ['required', 'integer', 'exists:puestos,id'],
            'fecha_inicio'             => ['required', 'date'],
            // El encargo puede no tener fin: dura hasta la designación del
            // titular (LOSEP, Art. 127; fase 5.2).
            'fecha_fin'                => ['required_if:tipo,subrogacion', 'nullable', 'date', 'after:fecha_inicio'],
            // La subrogación dice qué ausencia del titular la motiva, y de ella
            // sale el motivo; el encargo, que recae sobre un puesto vacante, no.
            'ausencia_tipo'            => ['required_if:tipo,subrogacion', 'nullable', new Enum(TipoAusenciaTitular::class)],
            'ausencia_id'              => ['nullable', 'integer'],
            'resolucion_numero'        => ['nullable', 'string', 'max:100'],
            'observacion'              => ['nullable', 'string', 'max:1000'],
        ];
    }
}
