import { SimpleGrid, Stack } from '@mantine/core'
import type { ReporteTickets } from '../../services/reportesTicService'
import { CargaPorTecnicoChart } from './CargaPorTecnicoChart'
import { IndicadoresFrenteMeta } from './IndicadoresFrenteMeta'
import { ParetoProblemasChart } from './ParetoProblemasChart'
import { SubareasChart } from './SubareasChart'

/**
 * Los cuatro gráficos del reporte de la mesa de ayuda (2026-12-12), los
 * mismos del PDF (`_graficos-indicadores`). Los dos primeros, lado a lado en
 * pantallas anchas; las subáreas y el Pareto, a todo el ancho, porque llevan
 * tres paneles y nombres largos. Sin tickets en el rango no se dibuja nada.
 */
export function ResumenGraficoTickets({ reporte }: { reporte: ReporteTickets }) {
  if (reporte.totales.abiertos === 0 && reporte.totales.resueltos === 0) return null

  return (
    <Stack gap="md">
      <SimpleGrid cols={{ base: 1, lg: 2 }} spacing="md">
        <IndicadoresFrenteMeta indicadores={reporte.indicadores} />
        <CargaPorTecnicoChart filas={reporte.por_tecnico} />
      </SimpleGrid>
      <SubareasChart filas={reporte.por_area} metas={reporte.metas} />
      <ParetoProblemasChart filas={reporte.por_problema} />
    </Stack>
  )
}
