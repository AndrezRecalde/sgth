<?php

namespace App\Exports\Tic;

/**
 * El reporte por contrato en Excel (PR E): una hoja con las cifras de cada
 * contrato y otra con cada requerimiento, como se ven en pantalla.
 */
final class ReporteContratosExcel
{
    /** @param  array<string, mixed>  $r  `ReporteContratosService::generar` */
    public static function libro(array $r): LibroReporteTic
    {
        $cifras = fn (array $c) => [
            $c['requerimientos'], $c['resueltos'], $c['no_cubiertos'], $c['sin_arreglo'], $c['devueltos'], $c['anulados'], $c['en_curso'],
            $c['dias_promedio'], $c['dias_maximo'], $c['dias_habiles_promedio'], $c['dias_habiles_maximo'],
        ];
        $contratos = array_map(fn (array $c) => [
            $c['proceso'], $c['tipo'], $c['proveedor'], $c['administrador'],
            LibroReporteTic::fecha($c['fecha_inicio']), LibroReporteTic::fecha($c['fecha_fin']), ...$cifras($c),
        ], $r['contratos']);
        if (count($r['contratos']) > 1) {
            $contratos[] = ['Total', '', '', '', '', '', ...$cifras($r['totales'])];
        }

        return new LibroReporteTic([
            new HojaReporteTic('Por contrato', [
                'Contrato', 'Tipo', 'Proveedor', 'Administrador', 'Desde', 'Hasta',
                'Requerimientos', 'Resueltos por el proveedor', 'No cubiertos', 'Sin arreglo', 'Devueltos a TIC', 'Tickets anulados', 'En curso',
                'Días promedio', 'Días máximo', 'Días hábiles promedio', 'Días hábiles máximo',
            ], $contratos),
            new HojaReporteTic('Requerimientos', [
                'Requerimiento', 'Contrato', 'Ticket', 'Asunto', 'Equipo', 'Escalado', 'Recibido', 'Requerimiento impreso', 'Atendido',
                'Situación', 'Técnico del proveedor', 'Días desde', 'Días', 'Días hábiles',
            ], array_map(fn (array $f) => [
                $f['numero'], $f['contrato'], $f['folio'], $f['asunto'], $f['equipo'],
                LibroReporteTic::fecha($f['escalado_en'], true), LibroReporteTic::fecha($f['recibido_en'], true),
                LibroReporteTic::fecha($f['requerimiento_en']), LibroReporteTic::fecha($f['atendido_en']),
                $f['situacion_etiqueta'], $f['tecnico_proveedor'],
                ['requerimiento' => 'El requerimiento', 'recepcion' => 'La recepción'][$f['dias_desde']] ?? '',
                self::dias($f['dias'], $f['en_curso']), self::dias($f['dias_habiles'], $f['en_curso']),
            ], $r['requerimientos']), ['A', 'C']),
        ]);
    }

    /** Los que siguen con el proveedor dicen hasta hoy: «5 (en curso)». */
    private static function dias(?int $dias, bool $enCurso): int|string|null
    {
        return $enCurso && $dias !== null ? "{$dias} (en curso)" : $dias;
    }
}
