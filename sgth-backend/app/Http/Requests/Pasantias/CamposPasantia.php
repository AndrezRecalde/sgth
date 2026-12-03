<?php

namespace App\Http\Requests\Pasantias;

use App\Enums\AutoidentificacionEtnica;
use App\Enums\ModalidadPasantia;
use App\Enums\TipoDiscapacidad;
use Illuminate\Validation\Rule;

/**
 * Las reglas de los datos del estudiante y de la práctica, que comparten el
 * registro y las correcciones (docs/diseno-pasantias.md, 6.4). Lo que depende
 * de la modalidad o de otras filas lo comprueba `ReglasPasantia`.
 */
final class CamposPasantia
{
    /** @return array<string, mixed> */
    public static function pasante(string $prefijo = '', ?string $tipoDocumento = null): array
    {
        $p = $prefijo === '' ? '' : "{$prefijo}.";

        return [
            "{$p}tipo_documento"                 => ['required', Rule::in(['cedula', 'pasaporte'])],
            "{$p}numero_documento"               => $tipoDocumento === 'cedula'
                ? ['required', 'string', 'regex:/^\d{10}$/']
                : ['required', 'string', 'regex:/^[A-Za-z0-9]{5,20}$/'],
            "{$p}nombres"                        => ['required', 'string', 'max:150'],
            "{$p}apellidos"                      => ['required', 'string', 'max:150'],
            "{$p}genero"                         => ['required', Rule::in(['masculino', 'femenino', 'otro'])],
            "{$p}fecha_nacimiento"               => ['required', 'date', 'before:today', 'after:1940-01-01'],
            "{$p}correo"                         => ['nullable', 'email', 'max:150'],
            "{$p}telefono"                       => ['nullable', 'string', 'max:30'],
            "{$p}contacto_emergencia_nombre"     => ['nullable', 'string', 'max:200'],
            "{$p}contacto_emergencia_parentesco" => ['nullable', 'string', 'max:60'],
            "{$p}contacto_emergencia_telefono"   => ['nullable', 'string', 'max:30'],
            "{$p}tiene_discapacidad"             => ['required', 'boolean'],
            "{$p}tipo_discapacidad"              => ["required_if_accepted:{$p}tiene_discapacidad", 'nullable', Rule::enum(TipoDiscapacidad::class)],
            "{$p}porcentaje_discapacidad"        => ["required_if_accepted:{$p}tiene_discapacidad", 'nullable', 'integer', 'between:1,100'],
            "{$p}autoidentificacion_etnica"      => ['nullable', Rule::enum(AutoidentificacionEtnica::class)],
            "{$p}representante_nombre"           => ['nullable', 'string', 'max:200'],
            "{$p}representante_documento"        => ["required_with:{$p}representante_nombre", 'nullable', 'string', 'max:20'],
            "{$p}representante_parentesco"       => ["required_with:{$p}representante_nombre", 'nullable', 'string', 'max:60'],
            "{$p}representante_telefono"         => ["required_with:{$p}representante_nombre", 'nullable', 'string', 'max:30'],
        ];
    }

    /** @return array<string, mixed> */
    public static function pasantia(): array
    {
        return [
            'modalidad'                    => ['required', Rule::enum(ModalidadPasantia::class)],
            'institucion_educativa_id'     => ['required', 'integer', 'exists:instituciones_educativas,id'],
            'convenio_id'                  => ['nullable', 'integer', 'exists:convenios_institucion_educativa,id'],
            'oficio_institucion_numero'    => ['required', 'string', 'max:80'],
            'oficio_institucion_fecha'     => ['required', 'date', 'before_or_equal:today'],
            'oficio_institucion_firmante'  => ['required', 'string', 'max:200'],
            'oficio_institucion_cargo'     => ['required', 'string', 'max:200'],
            'carrera'                      => ['required', 'string', 'max:200'],
            'nivel'                        => ['nullable', 'string', 'max:80'],
            'tutor_academico_nombre'       => ['nullable', 'string', 'max:200'],
            'tutor_academico_correo'       => ['nullable', 'email', 'max:150'],
            'tutor_academico_telefono'     => ['nullable', 'string', 'max:30'],
            'unidad_administrativa_id'     => ['required', 'integer', 'exists:unidades_administrativas,id'],
            'oficio_aceptacion_quipux'     => ['nullable', 'string', 'max:80'],
            'fecha_inicio'                 => ['required', 'date'],
            'fecha_fin_prevista'           => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'dias_jornada'                 => ['required', 'array', 'min:1'],
            'dias_jornada.*'               => ['integer', 'between:1,7', 'distinct'],
            'hora_entrada'                 => ['required', 'date_format:H:i'],
            'hora_salida'                  => ['required', 'date_format:H:i', 'after:hora_entrada'],
            'horas_requeridas'             => ['nullable', 'integer', 'between:1,5000'],
            'actividades_planificadas'     => ['required', 'string', 'max:4000'],
            'reconocimiento_mensual'       => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'certificacion_presupuestaria' => ['nullable', 'string', 'max:80'],
            'iess_entrada'                 => ['nullable', 'date'],
            'iess_salida'                  => ['nullable', 'date', 'after_or_equal:iess_entrada'],
        ];
    }

    /** @return array<string, string> */
    public static function atributosPasante(string $prefijo = ''): array
    {
        $p = $prefijo === '' ? '' : "{$prefijo}.";

        return [
            "{$p}tipo_documento"                 => 'tipo de documento',
            "{$p}numero_documento"               => 'número de documento',
            "{$p}nombres"                        => 'nombres',
            "{$p}apellidos"                      => 'apellidos',
            "{$p}genero"                         => 'género',
            "{$p}fecha_nacimiento"               => 'fecha de nacimiento',
            "{$p}correo"                         => 'correo',
            "{$p}telefono"                       => 'teléfono',
            "{$p}contacto_emergencia_nombre"     => 'contacto de emergencia',
            "{$p}contacto_emergencia_parentesco" => 'parentesco del contacto',
            "{$p}contacto_emergencia_telefono"   => 'teléfono del contacto',
            "{$p}tiene_discapacidad"             => 'discapacidad',
            "{$p}tipo_discapacidad"              => 'tipo de discapacidad',
            "{$p}porcentaje_discapacidad"        => 'porcentaje de discapacidad',
            "{$p}autoidentificacion_etnica"      => 'autoidentificación étnica',
            "{$p}representante_nombre"           => 'representante',
            "{$p}representante_documento"        => 'documento del representante',
            "{$p}representante_parentesco"       => 'parentesco del representante',
            "{$p}representante_telefono"         => 'teléfono del representante',
        ];
    }

    /** @return array<string, string> */
    public static function atributosPasantia(): array
    {
        return [
            'modalidad'                    => 'modalidad',
            'institucion_educativa_id'     => 'institución educativa',
            'convenio_id'                  => 'convenio',
            'oficio_institucion_numero'    => 'número del oficio',
            'oficio_institucion_fecha'     => 'fecha del oficio',
            'oficio_institucion_firmante'  => 'quien firma el oficio',
            'oficio_institucion_cargo'     => 'cargo de quien firma',
            'carrera'                      => 'carrera',
            'nivel'                        => 'nivel o semestre',
            'tutor_academico_nombre'       => 'tutor académico',
            'tutor_academico_correo'       => 'correo del tutor académico',
            'tutor_academico_telefono'     => 'teléfono del tutor académico',
            'unidad_administrativa_id'     => 'unidad',
            'oficio_aceptacion_quipux'     => 'oficio de aceptación',
            'fecha_inicio'                 => 'fecha de inicio',
            'fecha_fin_prevista'           => 'fecha de fin',
            'dias_jornada'                 => 'días de la jornada',
            'dias_jornada.*'               => 'día',
            'hora_entrada'                 => 'hora de entrada',
            'hora_salida'                  => 'hora de salida',
            'horas_requeridas'             => 'horas que pide la institución',
            'actividades_planificadas'     => 'actividades planificadas',
            'reconocimiento_mensual'       => 'reconocimiento mensual',
            'certificacion_presupuestaria' => 'certificación presupuestaria',
            'iess_entrada'                 => 'aviso de entrada al IESS',
            'iess_salida'                  => 'aviso de salida del IESS',
        ];
    }

    /** @return array<string, string> */
    public static function mensajes(string $prefijo = ''): array
    {
        $p = $prefijo === '' ? '' : "{$prefijo}.";

        return [
            "{$p}numero_documento.regex" => 'La cédula tiene 10 dígitos; el pasaporte, de 5 a 20 letras o números.',
            'dias_jornada.required'      => 'Marque al menos un día de la jornada.',
            'dias_jornada.min'           => 'Marque al menos un día de la jornada.',
            'hora_salida.after'          => 'La salida tiene que ser después de la entrada.',
        ];
    }
}
