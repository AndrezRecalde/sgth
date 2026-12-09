<?php

namespace App\Http\Requests\Autoservicio;

use App\Enums\DocumentoDeIdentidad;
use App\Enums\TipoCertificadoVotacion;
use App\Rules\LadoLargoMinimo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * La cédula o la papeleta que el servidor entrega desde el Portal
 * (docs/diseno-actualizacion-documentos-identidad.md, 4.5 y 6.3).
 *
 * - Cédula: el frente y el reverso en fotos, o un PDF con las dos caras, y su
 *   fecha de caducidad, que no puede haber pasado (regla 7).
 * - Papeleta: un archivo, qué presenta (votación, exención o multa; D5) y el
 *   número, si lo tiene.
 * - Las fotos, de un tamaño que se lea (regla 12). Lo que midió la guía de
 *   captura viaja en `medidas_captura` y solo informa (regla 13).
 *
 * Si hay un pedido abierto, si ya entregó o si tiene algo por validar lo mira
 * EntregaDocumentoService.
 */
class EntregarDocumentoIdentidadRequest extends FormRequest
{
    /** El mismo tope que los títulos y las cargas de «Mi perfil» (T4). */
    private const MAX_KB = 10240;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $documento = DocumentoDeIdentidad::tryFrom((string) $this->input('tipo_documento'));
        $esCedula = $documento === DocumentoDeIdentidad::CEDULA;
        $conReverso = $esCedula && $this->esImagen($this->file('archivo'));
        $minimo = ($documento ?? DocumentoDeIdentidad::CEDULA)->ladoLargoMinimo();

        return [
            'tipo_documento'    => ['required', Rule::enum(DocumentoDeIdentidad::class)],
            'archivo'           => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAX_KB, new LadoLargoMinimo($minimo)],
            // Solo la cédula en fotos: un PDF trae las dos caras, y la
            // papeleta va en un solo archivo.
            'reverso'           => [
                Rule::requiredIf($conReverso),
                Rule::prohibitedIf(! $conReverso),
                'nullable', 'file', 'mimes:jpg,jpeg,png', 'max:'.self::MAX_KB,
                new LadoLargoMinimo(DocumentoDeIdentidad::CEDULA->ladoLargoMinimo()),
            ],
            'fecha_vencimiento' => ['exclude_unless:tipo_documento,cedula_identidad', 'required', 'date', 'after_or_equal:today'],
            'tipo_certificado'  => ['exclude_unless:tipo_documento,papeleta_votacion', 'required', Rule::enum(TipoCertificadoVotacion::class)],
            'numero_documento'  => ['exclude_unless:tipo_documento,papeleta_votacion', 'nullable', 'string', 'max:20'],

            'medidas_captura'             => ['nullable', 'array:archivo,reverso'],
            'medidas_captura.*'           => ['array:ancho,alto,nitidez,advertida'],
            'medidas_captura.*.ancho'     => ['nullable', 'integer', 'min:1', 'max:20000'],
            'medidas_captura.*.alto'      => ['nullable', 'integer', 'min:1', 'max:20000'],
            'medidas_captura.*.nitidez'   => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'medidas_captura.*.advertida' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'archivo.required'                 => 'Adjunte la foto o el PDF del documento.',
            'archivo.mimes'                    => 'El documento tiene que ser una foto (JPG o PNG) o un PDF.',
            'archivo.max'                      => 'El archivo no puede pasar de 10 MB.',
            'reverso.required'                 => 'Falta la foto del reverso de la cédula.',
            'reverso.prohibited'               => 'El reverso solo se envía con la cédula en fotos: un PDF debe traer las dos caras, y la papeleta va en un solo archivo.',
            'reverso.mimes'                    => 'El reverso tiene que ser una foto (JPG o PNG).',
            'reverso.max'                      => 'La foto del reverso no puede pasar de 10 MB.',
            'fecha_vencimiento.after_or_equal' => 'La cédula ya caducó: renuévela en el Registro Civil y suba la nueva.',
        ];
    }

    public function attributes(): array
    {
        return [
            'tipo_documento'    => 'documento',
            'archivo'           => 'archivo',
            'reverso'           => 'reverso',
            'fecha_vencimiento' => 'fecha de caducidad',
            'tipo_certificado'  => 'tipo de papeleta',
            'numero_documento'  => 'número',
        ];
    }

    private function esImagen(mixed $archivo): bool
    {
        return $archivo instanceof UploadedFile && str_starts_with((string) $archivo->getMimeType(), 'image/');
    }
}
