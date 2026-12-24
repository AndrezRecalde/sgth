<?php

namespace App\Http\Requests\Expediente;

use App\Enums\EstadoContrato;
use App\Enums\TipoDeclaracion;
use App\Models\Expediente\DeclaracionJuramentada;
use App\Support\NombreDelServidor;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreDeclaracionJuramentadaRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    /** Un espacio de más, al copiarlo de la constancia, lo hacía otro código. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('codigo_barras'))) {
            $this->merge(['codigo_barras' => preg_replace('/\s+/u', '', $this->input('codigo_barras'))]);
        }
    }

    public function rules(): array
    {
        return [
            // Una declaración ya presentada: no puede tener fecha futura.
            'fecha_declaracion' => ['required', 'date', 'before_or_equal:today'],
            'codigo_barras'     => ['required', 'string', 'max:100', $this->codigoSinUsar(...)],
            'tipo_declaracion'  => ['required', new Enum(TipoDeclaracion::class)],
            // Solo si se eligió uno distinto del que propone el sistema.
            'contrato_id'       => [
                'nullable', 'integer',
                Rule::exists('contratos_servidor', 'id')
                    ->where('servidor_id', $this->route('servidorId'))
                    ->whereNot('estado', EstadoContrato::CANCELADO->value)
                    ->withoutTrashed(),
            ],
            // Lo que dice la constancia; vacío si aún no se verificó.
            'persona_expuesta'  => ['nullable', 'boolean'],
            'documento'         => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha_declaracion.before_or_equal' => 'La fecha de la declaración no puede ser futura.',
            'contrato_id.exists' => 'Ese vínculo no es de este servidor.',
            'documento.mimes'    => 'El documento debe ser un archivo PDF.',
            'documento.max'      => 'El documento no debe superar los 10 MB.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'fecha_declaracion' => 'fecha de la declaración',
            'codigo_barras'     => 'código de barras',
            'tipo_declaracion'  => 'tipo de declaración',
            'contrato_id'       => 'vínculo',
            'persona_expuesta'  => 'persona expuesta políticamente',
        ];
    }

    /**
     * El código de barras identifica la declaración en la Contraloría: es de
     * una sola persona. Hasta el 2026-12-24 se miraba solo dentro del mismo
     * expediente, y el mismo código entraba en dos servidores sin aviso. Se
     * dice en cuál está, porque el equivocado puede ser el otro.
     */
    private function codigoSinUsar(string $campo, mixed $codigo, Closure $fallar): void
    {
        $otra = DeclaracionJuramentada::query()
            ->whereHas('servidor')->with('servidor')
            ->where('codigo_barras', $codigo)
            ->when($this->route('id'), fn ($q, $id) => $q->whereKeyNot($id))
            ->first();

        if ($otra === null) {
            return;
        }

        $fallar((int) $otra->servidor_id === (int) $this->route('servidorId')
            ? 'Ese código de barras ya está registrado en este expediente.'
            : 'Ese código ya está en la declaración de '.NombreDelServidor::de($otra->servidor)
                .' (cédula '.$otra->servidor->cedula.'). Revise cuál de las dos lo tiene bien.');
    }
}
