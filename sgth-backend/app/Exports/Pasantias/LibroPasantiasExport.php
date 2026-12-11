<?php

namespace App\Exports\Pasantias;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Un Excel de varias hojas: el del Ministerio del Trabajo lleva «Pasantes» y «Resumen» (anexo C). */
final class LibroPasantiasExport implements WithMultipleSheets
{
    /** @param list<TablaPasantiasExport> $hojas */
    public function __construct(private readonly array $hojas) {}

    public function sheets(): array
    {
        return $this->hojas;
    }
}
