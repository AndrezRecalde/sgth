<?php

namespace App\Exports;

use App\Enums\EstadoPedidoDocumento;
use App\Enums\RegimenLaboral;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Quienes no entregaron todo lo que pidió una campaña de documentos
 * (docs/diseno-actualizacion-documentos-identidad.md, 7.2): una fila por
 * persona y documento, ordenada por unidad, con el motivo del último rechazo
 * y si tiene cuenta en el Portal. Es la lista que Talento Humano reparte a
 * cada unidad; lo que haga con ella lo decide fuera del sistema (D6).
 */
class IncumplidosCampanaDocumentosExport implements FromCollection, WithHeadings, ShouldAutoSize, WithStyles, WithTitle
{
    private const CABECERAS = [
        'CÉDULA', 'SERVIDOR', 'UNIDAD ADMINISTRATIVA', 'RÉGIMEN', 'DOCUMENTO', 'ESTADO',
        'MOTIVO DEL ÚLTIMO RECHAZO', 'CUENTA EN EL PORTAL',
    ];

    /** @param Collection<int, array{cedula: string, nombre: string, unidad: string, regimen: string|null, documento: string, estado: EstadoPedidoDocumento, motivo_rechazo: string|null, con_cuenta: bool}> $filas */
    public function __construct(private readonly Collection $filas) {}

    public function collection(): Collection
    {
        return $this->filas->map(fn (array $fila) => [
            $fila['cedula'],
            $fila['nombre'],
            $fila['unidad'],
            $fila['regimen'] ? (RegimenLaboral::tryFrom($fila['regimen'])?->etiqueta() ?? $fila['regimen']) : '',
            $fila['documento'],
            $fila['estado']->etiqueta(),
            $fila['motivo_rechazo'] ?? '',
            // Sin cuenta, no puede entregar: Talento Humano le sube el
            // documento como antes (diseño, 4.4).
            $fila['con_cuenta'] ? 'Sí' : 'No',
        ]);
    }

    public function headings(): array
    {
        return self::CABECERAS;
    }

    public function title(): string
    {
        return 'Sin entregar';
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'FF0D6EFD']],
            ],
        ];
    }
}
