<?php

namespace App\Enums;

/**
 * Los documentos de una pasantía (docs/diseno-pasantias.md, 6.4 y 7.1). La
 * lista la confirmó Talento Humano (D8, 2026-12-03).
 */
enum TipoDocumentoPasantia: string
{
    case OFICIO_INSTITUCION = 'oficio_institucion';
    case CEDULA = 'cedula';
    case MATRICULA = 'matricula';
    case CONVENIO_INDIVIDUAL = 'convenio_individual';
    case OFICIO_ACEPTACION = 'oficio_aceptacion';
    case AVISO_ENTRADA_IESS = 'aviso_entrada_iess';
    case AVISO_SALIDA_IESS = 'aviso_salida_iess';
    case HOJA_ASISTENCIA = 'hoja_asistencia';
    case EVALUACION_INSTITUCION = 'evaluacion_institucion';
    case OTRO = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::OFICIO_INSTITUCION     => 'Oficio de la institución educativa',
            self::CEDULA                 => 'Copia de la cédula',
            self::MATRICULA              => 'Certificado de matrícula',
            self::CONVENIO_INDIVIDUAL    => 'Convenio individual firmado',
            self::OFICIO_ACEPTACION      => 'Oficio de aceptación firmado',
            self::AVISO_ENTRADA_IESS     => 'Aviso de entrada al IESS',
            self::AVISO_SALIDA_IESS      => 'Aviso de salida del IESS',
            self::HOJA_ASISTENCIA        => 'Hoja de control de asistencia',
            self::EVALUACION_INSTITUCION => 'Evaluación de la institución educativa',
            self::OTRO                   => 'Otro',
        };
    }

    /**
     * Los que se piden al registrar (D8). Los de la pasantía del Ministerio del
     * Trabajo suman el convenio individual y el aviso de entrada al IESS.
     *
     * @return list<self>
     */
    public static function requeridos(ModalidadPasantia $modalidad): array
    {
        $base = [self::OFICIO_INSTITUCION, self::CEDULA, self::MATRICULA];

        return $modalidad->esPagada()
            ? [...$base, self::CONVENIO_INDIVIDUAL, self::AVISO_ENTRADA_IESS]
            : $base;
    }
}
