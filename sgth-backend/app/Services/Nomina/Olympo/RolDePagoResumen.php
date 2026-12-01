<?php

namespace App\Services\Nomina\Olympo;

/**
 * Un rol de pago en el listado del Portal: qué nómina es, de qué período y
 * cuánto. Los montos van como texto con dos decimales («1212.00»), igual que
 * los `decimal:2` del resto de la API.
 */
final readonly class RolDePagoResumen
{
    public function __construct(
        public int $id,
        /** Código de Olympo: NM (Mensual), EX (Extra Rol) o PPR (Pago Provisión). */
        public string $tipoCodigo,
        public string $tipo,
        /** AAAA-MM-DD */
        public string $periodoDesde,
        /** AAAA-MM-DD */
        public string $periodoHasta,
        public string $totalIngresos,
        public string $totalDescuentos,
        public string $aPagar,
    ) {}
}
