<?php

namespace App\Exports;

use App\Services\Bienes\Olympo\BienInstitucional;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * «Bienes institucionales» en Excel: lo filtrado en la consulta de TIC
 * (docs/diseno-bienes-olympo.md, 5.2, D6), en el estilo de los demás
 * exportables (el consolidado de permisos, 2026-11-24):
 *
 * - Título y, debajo, los filtros, cuántos bienes son y cuándo se generó,
 *   combinados sobre toda la tabla.
 * - El código, el código anterior y la cédula como texto: como número, Excel
 *   se come los ceros de «000397» y de «0802704171».
 * - La fecha de compra como fecha y el valor de compra como número, para
 *   ordenar y filtrar. **Sin total al pie**: es el valor de compra, no el
 *   actual, y el SGTH no suma ni deprecia los bienes (diseño, 4).
 * - Filtro en los encabezados y la tabla fija al desplazarse.
 *
 * Las filas de datos empiezan en la 5: 1 título, 2 subtítulo, 3 en blanco
 * —que se escribe `['']`, porque una fila `[]` no se escribe y corre todo lo
 * de abajo—, 4 encabezados.
 */
final class BienesInstitucionalesExport extends DefaultValueBinder implements FromArray, WithTitle, WithStrictNullComparison, WithEvents, WithCustomValueBinder
{
    private const PRIMERA = 5;
    private const ULTIMA_COLUMNA = 'L';
    private const VERDE = '17593F';
    private const BORDE = 'C6D2CC';
    private const SUPERFICIE = 'F2F6F4';

    /** Código, código anterior y cédula: texto, aunque parezcan números. */
    private const COLUMNAS_DE_TEXTO = ['B', 'C', 'I'];

    private const ANCHOS = [
        'A' => 7, 'B' => 10, 'C' => 18, 'D' => 40, 'E' => 34, 'F' => 30,
        'G' => 30, 'H' => 36, 'I' => 13, 'J' => 32, 'K' => 12, 'L' => 14,
    ];

    /**
     * @param  list<BienInstitucional>  $bienes
     */
    public function __construct(
        private readonly string $subtitulo,
        private readonly array $bienes,
    ) {}

    public function array(): array
    {
        $datos = [
            ['Bienes institucionales'],
            [$this->subtitulo],
            [''],
            [
                'N.º', 'Código', 'Código anterior', 'Bien', 'Descripción', 'Categoría', 'Ubicación',
                'Custodio', 'Cédula', 'Unidad del custodio', 'Compra', 'Valor de compra',
            ],
        ];

        if ($this->bienes === []) {
            $datos[] = ['Ningún bien cumple los filtros.'];

            return $datos;
        }

        foreach (array_values($this->bienes) as $i => $bien) {
            $custodio = $bien->custodio;
            $datos[] = [
                $i + 1,
                $bien->codigo,
                $bien->codigoAnterior ?? '',
                $bien->nombre,
                // En una sola línea: con saltos, la fila crece y la hoja no se lee.
                str_replace("\n", ' · ', (string) $bien->descripcion),
                $bien->categoria,
                $bien->ubicacion ?? '',
                match (true) {
                    $custodio === null => 'Sin custodio',
                    ! $custodio->activo => "{$custodio->nombre} (inactivo en Olympo)",
                    default => $custodio->nombre,
                },
                $custodio?->cedula ?? '',
                $custodio?->unidad ?? '',
                Date::PHPToExcel($bien->fechaCompra),
                $bien->valorCompra === null ? null : (float) $bien->valorCompra,
            ];
        }

        return $datos;
    }

    public function title(): string
    {
        return 'Bienes';
    }

    public function bindValue(Cell $cell, $value)
    {
        if (in_array($cell->getColumn(), self::COLUMNAS_DE_TEXTO, true)
            && $cell->getRow() >= self::PRIMERA && $value !== null && $value !== '') {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $evento) {
                $hoja = $evento->sheet->getDelegate();
                $ultimaColumna = self::ULTIMA_COLUMNA;

                $hoja->mergeCells("A1:{$ultimaColumna}1");
                $hoja->mergeCells("A2:{$ultimaColumna}2");
                $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB(self::VERDE);
                $hoja->getStyle('A2')->getFont()->setSize(9)->getColor()->setRGB('5B6B63');

                foreach (self::ANCHOS as $columna => $ancho) {
                    $hoja->getColumnDimension($columna)->setWidth($ancho);
                }

                $hoja->getStyle("A4:{$ultimaColumna}4")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '3D4D46']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::SUPERFICIE]],
                ]);
                $hoja->getStyle('L4')->getAlignment()->setHorizontal('right');

                if ($this->bienes === []) {
                    $hoja->mergeCells("A5:{$ultimaColumna}5");
                    $hoja->getStyle('A5')->getFont()->setItalic(true)->getColor()->setRGB('5B6B63');

                    return;
                }

                $primera = self::PRIMERA;
                $ultima = $primera + count($this->bienes) - 1;

                $hoja->getStyle("A4:{$ultimaColumna}{$ultima}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDE]]],
                ]);
                // Después del gris, para que no la pise.
                $hoja->getStyle("A4:{$ultimaColumna}4")->getBorders()->getBottom()
                    ->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB(self::VERDE);

                $hoja->getStyle("K{$primera}:K{$ultima}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                $hoja->getStyle("L{$primera}:L{$ultima}")->getNumberFormat()->setFormatCode('#,##0.00');

                $hoja->freezePane("A{$primera}");
                $hoja->setAutoFilter("A4:{$ultimaColumna}{$ultima}");

                $hoja->getPageSetup()
                    ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                    ->setPaperSize(PageSetup::PAPERSIZE_A4)
                    ->setFitToWidth(1)
                    ->setFitToHeight(0)
                    ->setRowsToRepeatAtTopByStartAndEnd(4, 4);
            },
        ];
    }
}
