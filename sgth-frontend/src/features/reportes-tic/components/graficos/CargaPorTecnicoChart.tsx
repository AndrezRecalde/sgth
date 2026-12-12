'use client'

import { useMemo } from 'react'
import ReactECharts from 'echarts-for-react'
import { Text } from '@mantine/core'
import { SectionCard } from '@/components/ui'
import { useEChartsColors } from '@/hooks/useEChartsColors'
import type { ReporteTickets } from '../../services/reportesTicService'
import { cargaPorTecnico, partesUsadas, type ParteCarga } from '../../utils/graficos'
import { opcionesBase } from './opcionesBase'

/**
 * Gráfico 2 del reporte de la mesa de ayuda (2026-12-12): los casos de cada
 * técnico asignado, apilados. Los resueltos en el período, dentro del plazo,
 * fuera de él o sin plazo, y los que tiene en curso hoy; el total va al final
 * de la barra.
 */
export function CargaPorTecnicoChart({ filas }: { filas: ReporteTickets['por_tecnico'] }) {
  const c = useEChartsColors()
  const carga = useMemo(() => cargaPorTecnico(filas), [filas])

  const option = useMemo(() => {
    const partes = partesUsadas(carga)
    const color: Record<ParteCarga, string> = { dentro: c.serie[1], fuera: c.serie[3], sinPlazo: c.serie[5], enCurso: c.serie[2] }

    return {
      ...opcionesBase(c),
      legend: { top: 0, left: 0, icon: 'roundRect', itemWidth: 10, itemHeight: 10, textStyle: { color: c.textoTenue } },
      grid: { top: 32, left: 8, right: 36, bottom: 4, containLabel: true },
      tooltip: { ...opcionesBase(c).tooltip, trigger: 'axis', axisPointer: { type: 'shadow' } },
      xAxis: { type: 'value', minInterval: 1, splitLine: { lineStyle: { color: c.borde, opacity: 0.6 } }, axisLabel: { color: c.textoTenue } },
      yAxis: {
        type: 'category',
        inverse: true,
        data: carga.map((t) => t.tecnico),
        axisTick: { show: false },
        axisLine: { lineStyle: { color: c.borde } },
        axisLabel: { color: c.texto, width: 150, overflow: 'truncate' },
      },
      series: partes.map((p, k) => ({
        name: p.etiqueta,
        type: 'bar',
        stack: 'casos',
        barMaxWidth: 22,
        data: carga.map((t) => t[p.clave]),
        itemStyle: { color: color[p.clave], borderColor: c.superficie, borderWidth: 1 },
        // El total, una sola vez, al final de la última parte.
        label: k === partes.length - 1
          ? { show: true, position: 'right', color: c.texto, fontWeight: 'bold', formatter: ({ dataIndex }: { dataIndex: number }) => String(carga[dataIndex].total) }
          : { show: false },
      })),
    }
  }, [carga, c])

  return (
    <SectionCard title="Casos por técnico asignado"
      description="Resueltos en el período, dentro o fuera del plazo, y los que tiene en curso hoy.">
      {carga.length === 0 ? (
        <Text size="sm" c="dimmed">Ningún técnico tuvo casos en el período.</Text>
      ) : (
        <ReactECharts option={option} style={{ height: Math.max(160, carga.length * 36 + 56) }} notMerge />
      )}
    </SectionCard>
  )
}
