'use client'

import { useMemo } from 'react'
import ReactECharts from 'echarts-for-react'
import { Text } from '@mantine/core'
import { SectionCard } from '@/components/ui'
import { useEChartsColors } from '@/hooks/useEChartsColors'
import type { ReporteTickets } from '../../services/reportesTicService'
import { paretoProblemas, partirEnLineas } from '../../utils/graficos'
import { ejePorcentaje, lineaDeMeta, opcionesBase } from './opcionesBase'

/**
 * Gráfico 4 del reporte de la mesa de ayuda (2026-12-12): el Pareto de los
 * casos recibidos por problema frecuente. Las barras son la parte de cada uno
 * y la línea, el acumulado, los dos en porcentaje sobre el mismo eje. En azul
 * los que juntos llegan al 80 %; en gris, el resto.
 */
export function ParetoProblemasChart({ filas }: { filas: ReporteTickets['por_problema'] }) {
  const c = useEChartsColors()
  const pareto = useMemo(() => paretoProblemas(filas), [filas])

  const option = useMemo(() => ({
    ...opcionesBase(c),
    legend: { top: 0, left: 0, itemWidth: 14, itemHeight: 10, textStyle: { color: c.textoTenue } },
    grid: { top: 36, left: 8, right: 16, bottom: 4, containLabel: true },
    tooltip: { ...opcionesBase(c).tooltip, trigger: 'axis', axisPointer: { type: 'shadow' }, valueFormatter: (v: number) => `${v} %` },
    xAxis: {
      type: 'category',
      data: pareto.map((p) => p.problema),
      axisTick: { show: false },
      axisLine: { lineStyle: { color: c.borde } },
      // Hasta ocho, el nombre entero en varias líneas; con más, inclinado y
      // recortado (el tooltip lo da entero).
      axisLabel: pareto.length > 8
        ? { color: c.textoTenue, interval: 0, rotate: 35, width: 140, overflow: 'truncate', fontSize: 11 }
        : { color: c.textoTenue, interval: 0, fontSize: 11, formatter: (nombre: string) => partirEnLineas(nombre, 18) },
    },
    yAxis: ejePorcentaje(c),
    series: [
      {
        name: '% de los casos',
        type: 'bar',
        barMaxWidth: 24,
        itemStyle: { color: c.serie[1] },
        data: pareto.map((p) => ({ value: p.parte, itemStyle: { color: p.principal ? c.serie[1] : c.serie[5], borderRadius: [4, 4, 0, 0] } })),
        markLine: lineaDeMeta(c, 'yAxis', 80, '80 %'),
      },
      {
        name: '% acumulado',
        type: 'line',
        data: pareto.map((p) => p.acumulado),
        lineStyle: { width: 2, color: c.serie[3] },
        itemStyle: { color: c.serie[3], borderColor: c.superficie, borderWidth: 2 },
        symbol: 'circle',
        symbolSize: 8,
      },
    ],
  }), [pareto, c])

  return (
    <SectionCard title="Problemas frecuentes (Pareto)"
      description="Casos recibidos, de mayor a menor. En azul, los que juntos llegan al 80 %: los que más conviene resolver.">
      {pareto.length === 0 ? (
        <Text size="sm" c="dimmed">Sin casos recibidos en el período.</Text>
      ) : (
        <ReactECharts option={option} style={{ height: 320 }} notMerge />
      )}
    </SectionCard>
  )
}
