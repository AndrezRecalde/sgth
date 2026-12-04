<?php

namespace App\Enums;

/**
 * Por qué una pasantía terminó antes de tiempo (docs/diseno-pasantias.md, 6.3;
 * D7). Con incumplimiento no se emite la constancia de horas (D7, confirmado).
 */
enum MotivoTerminacionPasantia: string
{
    case RENUNCIA = 'renuncia';
    case PEDIDO_INSTITUCION = 'pedido_institucion';
    case ABANDONO = 'abandono';
    case INCUMPLIMIENTO = 'incumplimiento';
    case TERMINACION_CONVENIO = 'terminacion_convenio';
    case OTRO = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::RENUNCIA             => 'Renuncia del estudiante',
            self::PEDIDO_INSTITUCION   => 'Pedido de la institución educativa',
            self::ABANDONO             => 'Abandono',
            self::INCUMPLIMIENTO       => 'Incumplimiento',
            self::TERMINACION_CONVENIO => 'Terminación del convenio',
            self::OTRO                 => 'Otro',
        };
    }

    /** Con este motivo no se entrega la constancia de horas (D7). */
    public function daConstancia(): bool
    {
        return $this !== self::INCUMPLIMIENTO;
    }
}
