<?php

namespace App\Exports\Pasantias;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Una hoja de los Excel de pasantías (docs/diseno-pasantias.md, 6.10 y anexo
 * C), con el estilo de los Excel del SGTH (#665): el encabezado arriba,
 * combinado sobre toda la tabla; una fila en blanco; los títulos de columna en
 * negrita con fondo, filtro y fijos al desplazarse; bordes finos; y cada
 * columna con su formato.
 *
 * La fila en blanco se escribe `['']`: una fila `[]` no se escribe y corre
 * todo lo de abajo (hallazgo del #665).
 */
final class TablaPasantiasExport extends DefaultValueBinder implements FromArray, WithTitle, WithEvents, WithCustomValueBinder, WithStrictNullComparison
{
    public const TEXTO = 'texto';
    public const FECHA = 'fecha';
    public const DINERO = 'dinero';
    public const DECIMAL = 'decimal';
    public const ENTERO = 'entero';

    private const VERDE = '17593F';
    private const BORDE = 'C6D2CC';
    private const SUPERFICIE = 'F2F6F4';

    /**
     * @param  list<string>  $encabezado  La primera línea es el título; las demás, el período y quién lo generó.
     * @param  list<string>  $columnas
     * @param  list<list<mixed>>  $filas  Las fechas, ya como número de serie de Excel.
     * @param  array<int, string>  $formatos  Por número de columna (desde 1): TEXTO, FECHA, DINERO, DECIMAL o ENTERO.
     * @param  array<int, int>  $anchos  Por número de columna.
     */
    public function __construct(
        private readonly string $hoja,
        private readonly array $encabezado,
        private readonly array $columnas,
        private readonly array $filas,
        private readonly array $formatos = [],
        private readonly array $anchos = [],
        private readonly string $vacio = 'Ninguna pasantía cumple esos criterios.',
    ) {}

    public function array(): array
    {
        return [
            ...array_map(fn (string $linea) => [$linea], $this->encabezado),
            [''],
            $this->columnas,
            ...($this->filas === [] ? [[$this->vacio]] : $this->filas),
        ];
    }

    public function title(): string
    {
        return $this->hoja;
    }

    /** La cédula y los demás textos que parecen números van como texto: si no, pierden el cero inicial. */
    public function bindValue(Cell $cell, $value)
    {
        $columna = Coordinate::columnIndexFromString($cell->getColumn());
        if ($cell->getRow() > $this->filaTitulos() && ($this->formatos[$columna] ?? null) === self::TEXTO
            && $value !== null && $value !== '') {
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
                $ultimaColumna = Coordinate::stringFromColumnIndex(count($this->columnas));
                $titulos = $this->filaTitulos();
                $primera = $titulos + 1;
                $ultima = $titulos + max(count($this->filas), 1);

                foreach (array_keys($this->encabezado) as $i) {
                    $fila = $i + 1;
                    $hoja->mergeCells("A{$fila}:{$ultimaColumna}{$fila}");
                    $fuente = $hoja->getStyle("A{$fila}")->getFont();
                    $i === 0
                        ? $fuente->setBold(true)->setSize(13)->getColor()->setRGB(self::VERDE)
                        : $fuente->setSize(9)->getColor()->setRGB('5B6B63');
                }

                foreach ($this->anchos as $columna => $ancho) {
                    $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($columna))->setWidth($ancho);
                }

                $rangoTitulos = "A{$titulos}:{$ultimaColumna}{$titulos}";
                $hoja->getStyle($rangoTitulos)->applyFromArray([
                    'font'      => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '3D4D46']],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::SUPERFICIE]],
                    'alignment' => ['wrapText' => true, 'vertical' => 'center'],
                ]);
                // Alto para dos renglones: «Fecha de nacimiento» y otros títulos se parten.
                $hoja->getRowDimension($titulos)->setRowHeight(30);

                if ($this->filas === []) {
                    $hoja->mergeCells("A{$primera}:{$ultimaColumna}{$primera}");
                    $hoja->getStyle("A{$primera}")->getFont()->setItalic(true)->getColor()->setRGB('5B6B63');

                    return;
                }

                $hoja->getStyle("A{$titulos}:{$ultimaColumna}{$ultima}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDE]]],
                ]);
                // Después del gris, para que no la pise.
                $hoja->getStyle($rangoTitulos)->getBorders()->getBottom()
                    ->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB(self::VERDE);

                foreach ($this->formatos as $columna => $formato) {
                    $codigo = match ($formato) {
                        self::FECHA   => 'dd/mm/yyyy',
                        self::DINERO  => '#,##0.00',
                        self::DECIMAL => '0.0',
                        self::ENTERO  => '0',
                        default       => null,
                    };
                    if ($codigo) {
                        $letra = Coordinate::stringFromColumnIndex($columna);
                        $hoja->getStyle("{$letra}{$primera}:{$letra}{$ultima}")->getNumberFormat()->setFormatCode($codigo);
                    }
                }

                $hoja->freezePane("A{$primera}");
                $hoja->setAutoFilter("A{$titulos}:{$ultimaColumna}{$ultima}");
                $hoja->getPageSetup()
                    ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                    ->setPaperSize(PageSetup::PAPERSIZE_A4)
                    ->setFitToWidth(1)
                    ->setFitToHeight(0)
                    ->setRowsToRepeatAtTopByStartAndEnd($titulos, $titulos);
            },
        ];
    }

    private function filaTitulos(): int
    {
        return count($this->encabezado) + 2;
    }
}
