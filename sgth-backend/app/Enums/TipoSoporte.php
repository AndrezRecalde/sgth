<?php

namespace App\Enums;

/**
 * Qué hizo TIC en un ticket (2026-12-19; docs/diseno-mantenimientos-y-proveedor-tic.md, §3A).
 *
 * Lo elige el técnico al resolver, porque quien llama no sabe qué tiene el
 * equipo: dice «la impresora no funciona», y recién quien la revisa sabe si
 * fue un cable o los rodillos. Es obligatorio y no tiene valor por defecto.
 * La categoría, en cambio, la eligen el servidor o el coordinador al crear el
 * ticket: dice de qué se trata, no qué se hizo.
 *
 * Los tres de mantenimiento dejan el mantenimiento en la ficha del equipo, con
 * el mismo tipo, y por eso piden el equipo. Se eligen por el motivo, no por la
 * tarea: limpiar los rodillos de una impresora que falló es un correctivo.
 *
 * «Entrega de consumibles» la pone el sistema al cerrar el ticket con la
 * entrega. A mano se elige solo en un pedido de consumibles que TIC resolvió
 * con lo que guarda, sin pasar por Bodega.
 */
enum TipoSoporte: string
{
    case SOPORTE_USUARIOS = 'soporte_usuarios';
    case SOPORTE_SOFTWARE = 'soporte_software';
    case SOPORTE_HARDWARE = 'soporte_hardware';
    case CORRECTIVO = 'correctivo';
    case PREVENTIVO = 'preventivo';
    case REPOTENCIACION = 'repotenciacion';
    case ENTREGA_CONSUMIBLES = 'entrega_consumibles';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SOPORTE_USUARIOS    => 'Soporte a usuarios',
            self::SOPORTE_SOFTWARE    => 'Soporte de software',
            self::SOPORTE_HARDWARE    => 'Soporte de hardware',
            self::CORRECTIVO          => 'Mantenimiento correctivo',
            self::PREVENTIVO          => 'Mantenimiento preventivo',
            self::REPOTENCIACION      => 'Repotenciación',
            self::ENTREGA_CONSUMIBLES => 'Entrega de consumibles',
        };
    }

    /** El mantenimiento que deja en la ficha del equipo, o null si no deja ninguno. */
    public function mantenimiento(): ?TipoMantenimiento
    {
        return TipoMantenimiento::tryFrom($this->value);
    }

    /** Los que elige el técnico en cualquier ticket: todos menos la entrega de consumibles. */
    public static function elegibles(): array
    {
        return array_values(array_filter(self::cases(), fn (self $t) => $t !== self::ENTREGA_CONSUMIBLES));
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
