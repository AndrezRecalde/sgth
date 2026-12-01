<?php

namespace App\Services\Nomina\Olympo;

/**
 * Una línea del rol tal como la imprime Olympo: el concepto y su valor, en la
 * columna de ingresos o en la de descuentos. Siempre una de las dos.
 */
final readonly class LineaRolDePago
{
    public function __construct(
        public string $concepto,
        public ?string $ingreso,
        public ?string $descuento,
    ) {}
}
