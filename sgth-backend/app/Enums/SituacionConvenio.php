<?php

namespace App\Enums;

/**
 * En qué punto está un convenio con una institución educativa. No se guarda:
 * sale de sus fechas y de si se dio por terminado (docs/diseno-pasantias.md,
 * 6.8).
 */
enum SituacionConvenio: string
{
    case POR_INICIAR = 'por_iniciar';
    case VIGENTE = 'vigente';
    case POR_VENCER = 'por_vencer';
    case VENCIDO = 'vencido';
    case TERMINADO = 'terminado';

    /** Con cuántos días de anticipación se avisa que vence. */
    public const DIAS_DE_AVISO = 60;

    public function etiqueta(): string
    {
        return match ($this) {
            self::POR_INICIAR => 'Por iniciar',
            self::VIGENTE     => 'Vigente',
            self::POR_VENCER  => 'Por vencer',
            self::VENCIDO     => 'Vencido',
            self::TERMINADO   => 'Terminado',
        };
    }

    /** Con él se puede recibir estudiantes hoy. */
    public function rige(): bool
    {
        return $this === self::VIGENTE || $this === self::POR_VENCER;
    }
}
