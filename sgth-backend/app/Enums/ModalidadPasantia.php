<?php

namespace App\Enums;

/**
 * Cómo llega un estudiante a hacer su práctica en el GADPE
 * (docs/diseno-pasantias.md, 6.2).
 *
 * Solo la pasantía del Ministerio del Trabajo se paga: lleva reconocimiento
 * económico de al menos un tercio del salario básico y afiliación al IESS
 * (Acuerdo MDT-2017-0109, arts. 11 y 12). Las prácticas son académicas: sus
 * horas las fija la institución educativa (Reglamento de Régimen Académico,
 * art. 42) y no generan pago (LOSEP, art. 59).
 *
 * Talento Humano recibe las cuatro (D1, 2026-12-03) y enciende o apaga cada
 * una en `modalidades_pasantia`.
 */
enum ModalidadPasantia: string
{
    case PASANTIA = 'pasantia';
    case PRACTICA_LABORAL = 'practica_laboral';
    case SERVICIO_COMUNITARIO = 'servicio_comunitario';
    case PRACTICA_BACHILLERATO = 'practica_bachillerato';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PASANTIA              => 'Pasantía (Ministerio del Trabajo)',
            self::PRACTICA_LABORAL      => 'Práctica preprofesional laboral',
            self::SERVICIO_COMUNITARIO  => 'Práctica de servicio comunitario',
            self::PRACTICA_BACHILLERATO => 'Práctica de bachillerato',
        };
    }

    /** Lo que la distingue, para quien decide si la institución la recibe. */
    public function descripcion(): string
    {
        return match ($this) {
            self::PASANTIA              => 'Con reconocimiento económico y afiliación al IESS; de 3 a 6 meses.',
            self::PRACTICA_LABORAL      => 'Sin pago; las horas las fija la universidad o el instituto.',
            self::SERVICIO_COMUNITARIO  => 'Sin pago; vinculación con la sociedad que pide la institución educativa.',
            self::PRACTICA_BACHILLERATO => 'Sin pago; estudiantes de colegio, que pueden ser menores de edad.',
        };
    }

    /** Cómo se nombra dentro de una frase: «realizó su práctica de bachillerato». */
    public function enTexto(): string
    {
        return match ($this) {
            self::PASANTIA              => 'pasantía',
            self::PRACTICA_LABORAL      => 'práctica preprofesional laboral',
            self::SERVICIO_COMUNITARIO  => 'práctica de servicio comunitario',
            self::PRACTICA_BACHILLERATO => 'práctica de bachillerato',
        };
    }

    /** Solo la del Ministerio del Trabajo lleva reconocimiento económico e IESS. */
    public function esPagada(): bool
    {
        return $this === self::PASANTIA;
    }
}
