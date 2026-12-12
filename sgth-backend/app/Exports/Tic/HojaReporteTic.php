<?php

namespace App\Exports\Tic;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Una hoja de los reportes de TIC (fase 4.2): título, encabezados en negrita y
 * filas. `WithStrictNullComparison`: sin él, un 0 se escribe como celda vacía.
 */
final class HojaReporteTic extends DefaultValueBinder implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithCustomValueBinder
{
    /**
     * @param  list<string>  $encabezados
     * @param  list<list<mixed>>  $filas
     * @param  list<string>  $columnasDeTexto  letras de las columnas que van como texto
     */
    public function __construct(
        private readonly string $titulo,
        private readonly array $encabezados,
        private readonly array $filas,
        private readonly array $columnasDeTexto = [],
    ) {}

    /**
     * Las columnas de códigos van como texto (2026-12-12): si no, Excel toma
     * «903001» por un número, y un código que empieza con cero lo perdería.
     */
    public function bindValue(Cell $cell, $value)
    {
        if (in_array($cell->getColumn(), $this->columnasDeTexto, true)
            && $cell->getRow() > 1 && $value !== null && $value !== '') {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function array(): array
    {
        return $this->filas;
    }

    public function headings(): array
    {
        return $this->encabezados;
    }

    /** Excel no admite más de 31 caracteres ni algunos signos en el nombre de una hoja. */
    public function title(): string
    {
        return mb_substr(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $this->titulo), 0, 31);
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
