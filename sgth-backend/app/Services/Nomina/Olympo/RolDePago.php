<?php

namespace App\Services\Nomina\Olympo;

/**
 * Un rol de pago completo: el encabezado y las líneas del PDF de Olympo.
 *
 * El departamento, el cargo y la fecha de ingreso salen del rol, no de la
 * ficha actual del empleado: el rol de un mes pasado muestra la unidad y el
 * cargo que tenía el servidor en ese mes.
 */
final readonly class RolDePago
{
    /**
     * @param  list<LineaRolDePago>  $lineas
     */
    public function __construct(
        public RolDePagoResumen $resumen,
        public string $institucion,
        public string $servidor,
        public ?string $identificacion,
        public ?string $correo,
        public ?string $departamento,
        public ?string $cargo,
        /** AAAA-MM-DD */
        public ?string $fechaIngreso,
        public ?string $observacion,
        public array $lineas,
    ) {}
}
