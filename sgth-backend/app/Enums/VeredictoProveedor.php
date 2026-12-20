<?php

namespace App\Enums;

/**
 * Lo que dijo el proveedor de un ticket escalado a su contrato
 * (docs/diseno-mantenimientos-y-proveedor-tic.md, §4.6). Lo registra el
 * administrador del contrato.
 *
 * Atendido o reemplazado: el ticket queda resuelto y deja un mantenimiento
 * correctivo del proveedor en la ficha del equipo. No cubierto o sin arreglo:
 * vuelve al técnico de TIC, que decide qué sigue; si no tiene arreglo, él
 * propone la baja al resolverlo.
 */
enum VeredictoProveedor: string
{
    case ATENDIDO = 'atendido';
    case REEMPLAZADO = 'reemplazado';
    case NO_CUBIERTO = 'no_cubierto';
    case SIN_ARREGLO = 'sin_arreglo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::ATENDIDO    => 'Atendido',
            self::REEMPLAZADO => 'Reemplazado',
            self::NO_CUBIERTO => 'No cubierto por el contrato',
            self::SIN_ARREGLO => 'Sin arreglo',
        };
    }

    /** El proveedor lo resolvió: el ticket queda resuelto, con su mantenimiento. */
    public function resuelve(): bool
    {
        return $this === self::ATENDIDO || $this === self::REEMPLAZADO;
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(fn (self $v) => $v->value, self::cases());
    }
}
