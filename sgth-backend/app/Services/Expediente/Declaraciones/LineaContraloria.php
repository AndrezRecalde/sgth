<?php

namespace App\Services\Expediente\Declaraciones;

use App\Enums\TipoNombramiento;
use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\DeclaracionJuramentada;

/**
 * La línea del archivo .txt que se sube a la Contraloría, en «Movimiento de
 * personal Masivo»: los ocho campos de esa pantalla, en su orden y separados
 * por `|` (docs/diseno-declaraciones-juramentadas.md, sección 5). El campo que
 * no aplica va vacío.
 */
final readonly class LineaContraloria
{
    private function __construct(
        public string $cedula,
        public string $apellidos,
        public string $nombres,
        public string $nombramiento,
        public string $contrato,
        public string $declaracion,
        public string $cargo,
        public string $codigo,
    ) {}

    public static function de(DeclaracionJuramentada $declaracion, ?ContratoServidor $vinculo): self
    {
        $servidor = $declaracion->servidor;
        [$nombramiento, $contrato] = $vinculo?->tipo_nombramiento
            ? self::textosDelVinculo($vinculo->tipo_nombramiento)
            : ['', ''];

        return new self(
            cedula: self::limpiar($servidor?->cedula),
            apellidos: self::limpiar($servidor?->apellido.' '.$servidor?->segundo_apellido),
            nombres: self::limpiar($servidor?->nombre.' '.$servidor?->segundo_nombre),
            nombramiento: $nombramiento,
            contrato: $contrato,
            declaracion: $declaracion->tipo_declaracion->etiquetaContraloria(),
            cargo: self::limpiar($vinculo?->puesto?->cargo?->nombre),
            codigo: self::limpiar($declaracion->codigo_barras),
        );
    }

    /**
     * El tipo de nombramiento y el tipo de contrato: siempre va lleno uno y
     * vacío el otro. El nombramiento y la elección popular van en el primero.
     *
     * Los textos son los de la pantalla de la Contraloría, menos dos que no
     * menciona:
     * - la elección popular va como PERIODO FIJO (Talento Humano, 2026-12-24);
     * - los servicios profesionales van con ese mismo nombre (Talento Humano,
     *   2026-12-25). El archivo de enero de 2026 se aceptó después de
     *   corregirlo y ya no lo tienen, así que solo la primera carga dirá si la
     *   plataforma lo acepta. Se cambia aquí y en ningún otro sitio.
     *
     * @return array{0: string, 1: string}
     */
    public static function textosDelVinculo(TipoNombramiento $tipo): array
    {
        return match ($tipo) {
            TipoNombramiento::PERMANENTE              => ['PERMANENTE', ''],
            TipoNombramiento::PROVISIONAL             => ['PROVISIONAL', ''],
            TipoNombramiento::LIBRE_NOMBRAMIENTO      => ['LIBRE NOMBRAMIENTO Y REMOCION', ''],
            TipoNombramiento::ELECCION_POPULAR        => ['PERIODO FIJO', ''],
            TipoNombramiento::SERVICIOS_OCASIONALES   => ['', 'SERVICIOS OCASIONALES'],
            TipoNombramiento::CODIGO_TRABAJO          => ['', 'CONTRATO INDIVIDUAL DE TRABAJO A TIEMPO INDEFINIDO'],
            TipoNombramiento::SERVICIOS_PROFESIONALES => ['', 'SERVICIOS PROFESIONALES'],
        };
    }

    public function texto(): string
    {
        return implode('|', [
            $this->cedula, $this->apellidos, $this->nombres,
            $this->nombramiento, $this->contrato, $this->declaracion,
            $this->cargo, $this->codigo,
        ]);
    }

    /**
     * En mayúsculas, sin espacios dobles y sin nada que parta la línea: un `|`
     * dentro de un cargo correría todos los campos que siguen.
     */
    private static function limpiar(?string $valor): string
    {
        return mb_strtoupper(trim(preg_replace('/[|\s]+/u', ' ', (string) $valor)));
    }
}
