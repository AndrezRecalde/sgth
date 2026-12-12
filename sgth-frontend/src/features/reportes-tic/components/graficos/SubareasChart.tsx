'use client'

import { useMemo } from 'react'
import ReactECharts from 'echarts-for-react'
import { SimpleGrid, Text } from '@mantine/core'
import { SectionCard } from '@/components/ui'
import { useEChartsColors, type EChartsColors } from '@/hooks/useEChartsColors'
import type { ClaveIndicador, ReporteTickets } from '../../services/reportesTicService'
import { areasConCasos, partirEnLineas } from '../../utils/graficos'
import { ejePorcentaje, lineaDeMeta, opcionesBase } from './opcionesBase'

type Fila = ReporteTickets['por_area'][number]

const PANELES: { titulo: string; campo: 'eficacia' | 'cumplimiento_sla' | 'efectividad'; meta: ClaveIndicador }[] = [
  { titulo: 'Eficacia', campo: 'eficacia', meta: 'eficacia' },
  { titulo: 'Eficiencia', campo: 'cumplimiento_sla', meta: 'eficiencia' },
  { titulo: 'Efectividad', campo: 'efectividad', meta: 'efectividad' },
]

function opcionPanel(c: EChartsColors, areas: Fila[], campo: (typeof PANELES)[number]['campo'], meta: number) {
  return {
    ...opcionesBase(c),
    grid: { top: 16, left: 4, right: 4, bottom: 4, containLabel: true },
    tooltip: { ...opcionesBase(c).tooltip, trigger: 'axis', axisPointer: { type: 'shadow' }, valueFormatter: (v: number | null) => (v === null ? '—' : `${v} %`) },
    xAxis: {
      type: 'category',
      data: areas.map((a) => a.area),
      axisTick: { show: false },
      axisLine: { lineStyle: { color: c.borde } },
      axisLabel: { color: c.textoTenue, interval: 0, fontSize: 11, formatter: (nombre: string) => partirEnLineas(nombre, 14) },
    },
    yAxis: ejePorcentaje(c),
    series: [{
      type: 'bar',
      barMaxWidth: 24,
      // En rojo la subárea que no llega a la meta; sin dato, sin barra.
      data: areas.map((a) => ({
        value: a[campo],
        itemStyle: { color: a[campo] !== null && a[campo] < meta ? c.serie[4] : c.serie[1], borderRadius: [4, 4, 0, 0] },
      })),
      label: { show: true, position: 'top', color: c.texto, fontSize: 11, formatter: ({ value }: { value: number | null }) => (value === null ? '' : `${value} %`) },
      // La meta ya va en el título del panel: la línea, sin rótulo, no tapa las cifras.
      markLine: { ...lineaDeMeta(c, 'yAxis', meta, ''), label: { show: false } },
    }],
  }
}

/**
 * Gráfico 3 del reporte de la mesa de ayuda (2026-12-12): eficacia,
 * eficiencia y efectividad de cada subárea de TIC, un panel por indicador con
 * su meta punteada. Solo las subáreas que tuvieron casos.
 */
export function SubareasChart({ filas, metas }: { filas: ReporteTickets['por_area']; metas: ReporteTickets['metas'] }) {
  const c = useEChartsColors()
  const areas = useMemo(() => areasConCasos(filas), [filas])
  const opciones = useMemo(
    () => PANELES.map((p) => ({ ...p, option: opcionPanel(c, areas, p.campo, metas[p.meta]) })),
    [c, areas, metas],
  )

  return (
    <SectionCard title="Indicadores por subárea de TIC" description="En rojo, la subárea que no llega a la meta (línea punteada).">
      {areas.length === 0 ? (
        <Text size="sm" c="dimmed">Ninguna subárea tuvo casos en el período.</Text>
      ) : (
        <SimpleGrid cols={{ base: 1, sm: 3 }} spacing="sm">
          {opciones.map((p) => (
            <div key={p.campo}>
              <Text size="sm" fw={600}>{p.titulo} <Text span size="xs" c="dimmed">· meta {metas[p.meta]} %</Text></Text>
              <ReactECharts option={p.option} style={{ height: 220 }} notMerge />
            </div>
          ))}
        </SimpleGrid>
      )}
    </SectionCard>
  )
}
