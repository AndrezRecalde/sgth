<?php

namespace App\Services\Expediente\Declaraciones;

use App\Enums\TipoDeclaracion;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\Servidor;
use Carbon\CarbonInterface;

/**
 * Una declaración que alguien debería tener y no está registrada.
 *
 * `fecha` es de dónde sale: el día del ingreso, el de la salida o, en la
 * periódica, el de la última declaración. `limite`, hasta cuándo la presenta.
 */
final readonly class DeclaracionPorPresentar
{
    public function __construct(
        public TipoDeclaracion $tipo,
        public Servidor $servidor,
        public ContratoServidor $vinculo,
        public CarbonInterface $fecha,
        public CarbonInterface $limite,
    ) {}

    /** Negativo si el plazo ya pasó. */
    public function diasRestantes(): int
    {
        return (int) today()->diffInDays($this->limite->copy()->startOfDay());
    }
}
