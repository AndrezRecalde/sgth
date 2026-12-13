<?php

namespace App\Http\Requests\InventarioTi;

/**
 * El número de soporte del sistema anterior de TIC ya no se acepta al
 * registrar (2026-12-12: el sistema anterior quedó obsoleto). Los números
 * viejos siguen en el historial y en el buscador; los trae solo la carga del
 * Excel. Lo usan la entrega, la devolución, el mantenimiento y la baja.
 */
final class SinSoporteAnterior
{
    public const MENSAJE = 'El sistema anterior ya no se usa: el soporte se registra como ticket de la mesa de ayuda.';
}
