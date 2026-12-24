<?php

namespace App\Services\Expediente\Declaraciones;

use App\Models\Expediente\ContratoServidor;
use App\Models\Expediente\DeclaracionJuramentada;

/**
 * Una declaración con lo que se informará de ella: su vínculo y su línea.
 *
 * `avisos` es lo que conviene revisar antes de subir el archivo. Es `null`
 * donde no se ha revisado —el listado—, que no es lo mismo que no tener avisos.
 */
final readonly class DeclaracionInformada
{
    /** @param  list<array{codigo: string, texto: string}>|null  $avisos */
    public function __construct(
        public DeclaracionJuramentada $declaracion,
        public ?ContratoServidor $vinculo,
        public LineaContraloria $linea,
        public ?array $avisos = null,
    ) {}

    /** @param  list<array{codigo: string, texto: string}>  $avisos */
    public function conAvisos(array $avisos): self
    {
        return new self($this->declaracion, $this->vinculo, $this->linea, $avisos);
    }
}
