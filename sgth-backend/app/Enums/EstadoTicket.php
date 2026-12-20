<?php

namespace App\Enums;

/**
 * El ticket de la mesa de ayuda (docs/diseno-subsistema-tic.md, 4.3). Las
 * transiciones viven en `TransicionTicket::TRANSICIONES`.
 */
enum EstadoTicket: string
{
    case ABIERTO           = 'abierto';
    case ASIGNADO          = 'asignado';
    case EN_PROCESO        = 'en_proceso';
    case PENDIENTE_USUARIO = 'pendiente_usuario';
    // Con el proveedor (docs/diseno-mantenimientos-y-proveedor-tic.md, §4.1):
    // escalado y avisado, todavía sin recibir por el administrador del
    // contrato; y ya recibido, mientras el proveedor lo atiende.
    case POR_PROVEEDOR     = 'por_proveedor';
    case CON_PROVEEDOR     = 'con_proveedor';
    case RESUELTO          = 'resuelto';
    case CERRADO           = 'cerrado';
    // Duplicado o mal registrado, con motivo.
    case ANULADO           = 'anulado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::ABIERTO           => 'Abierto',
            self::ASIGNADO          => 'Asignado',
            self::EN_PROCESO        => 'En proceso',
            self::PENDIENTE_USUARIO => 'Esperando al usuario',
            self::POR_PROVEEDOR     => 'Por recibir del administrador',
            self::CON_PROVEEDOR     => 'Con el proveedor',
            self::RESUELTO          => 'Resuelto',
            self::CERRADO           => 'Cerrado',
            self::ANULADO           => 'Anulado',
        };
    }

    /** Los que ya no cambian. */
    public function final(): bool
    {
        return $this === self::CERRADO || $this === self::ANULADO;
    }

    /**
     * Los dos del proveedor: de ahí sale solo con el administrador del
     * contrato (recibir, devolver, el veredicto) o anulado.
     */
    public function conElProveedor(): bool
    {
        return $this === self::POR_PROVEEDOR || $this === self::CON_PROVEEDOR;
    }

    /**
     * El reloj del SLA se detiene: esperando al usuario (4.3), y con el
     * proveedor, porque ese tiempo no es de TIC (§4.8).
     */
    public function pausaElSla(): bool
    {
        return $this === self::PENDIENTE_USUARIO || $this->conElProveedor();
    }

    /** @return list<string> Los que siguen en la cola de alguien. */
    public static function enCurso(): array
    {
        return [
            self::ABIERTO->value, self::ASIGNADO->value, self::EN_PROCESO->value, self::PENDIENTE_USUARIO->value,
            self::POR_PROVEEDOR->value, self::CON_PROVEEDOR->value,
        ];
    }

    /** @return list<string> La pestaña «Proveedor» de la bandeja. */
    public static function delProveedor(): array
    {
        return [self::POR_PROVEEDOR->value, self::CON_PROVEEDOR->value];
    }
}
