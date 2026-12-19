'use client'

import { useState } from 'react'
import { SimpleGrid, Stack } from '@mantine/core'
import { IconCircleCheck, IconClockHour4, IconInbox, IconLifebuoy, IconStar, IconUserShare } from '@tabler/icons-react'
import { DataState, SectionCard, SgthTable, StatCard, Toolbar } from '@/components/ui'
import { hoyIso } from '@/lib/fecha'
import { useReporteTic } from '../hooks/useReportesTic'
import { valorIndicador } from '../utils/indicadores'
import { DescargasReporte } from './DescargasReporte'
import { ResumenGraficoTickets } from './graficos/ResumenGraficoTickets'
import { IndicadorCard } from './IndicadorCard'
import { RangoFechas, type Rango } from './RangoFechas'
import { columnasPorArea, columnasPorCategoria, columnasPorProblema, columnasPorTecnico, columnasPorTipoSoporte } from './tickets.columns'

const horas = (v: number | null | undefined) => (v === null || v === undefined ? '—' : `${Number.isInteger(v) ? v : v.toFixed(1)} h`)

/**
 * El trabajo de la mesa de ayuda en un rango: los indicadores con su meta
 * (2026-12-11), sus cuatro gráficos (2026-12-12) y las cifras por subárea de
 * TIC, técnico asignado, categoría y problema frecuente. Recibidos son los
 * abiertos en el rango; resueltos, los resueltos en él.
 */
export function ReporteTicketsPanel() {
  const [rango, setRango] = useState<Rango>(() => ({ desde: `${hoyIso().slice(0, 8)}01`, hasta: hoyIso() }))
  const { data, isLoading, error } = useReporteTic('tickets', rango)
  const t = data?.totales
  const metas = data?.metas

  return (
    <>
      <Toolbar actions={<DescargasReporte reporte="tickets" parametros={rango} disabled={!data} />}>
        <RangoFechas rango={rango} onChange={setRango} />
      </Toolbar>

      <SimpleGrid cols={{ base: 2, md: 5 }}>
        <StatCard label="Recibidos" value={t?.abiertos ?? 0} icon={IconInbox} loading={isLoading} />
        <StatCard label="Resueltos" value={t?.resueltos ?? 0} icon={IconCircleCheck} loading={isLoading}
          hint={t?.cumplimiento_sla !== null && t ? `${t.cumplimiento_sla} % dentro del plazo` : undefined} />
        {/* Lo que tarda en tener técnico consume el plazo del técnico (2026-11-06). */}
        <StatCard label="Hasta la asignación" value={horas(t?.horas_asignacion)} icon={IconUserShare} loading={isLoading}
          hint="Promedio en horas hábiles" />
        <StatCard label="Tiempo de resolución" value={horas(t?.horas_resolucion)} icon={IconClockHour4} loading={isLoading}
          hint="Promedio en horas hábiles" />
        <StatCard label="Satisfacción" value={valorIndicador(t?.satisfaccion ?? null, '/ 5')} icon={IconStar} loading={isLoading}
          hint={t ? `${t.encuestas} encuestas` : undefined} />
      </SimpleGrid>

      <DataState loading={isLoading} error={error} empty={!data?.por_tecnico.length && !data?.por_categoria.length}
        emptyProps={{ icon: IconLifebuoy, title: 'Sin tickets en el rango', description: 'Elija otro rango de fechas.' }}>
        <Stack gap="md">
          <SectionCard title="Indicadores del período"
            description="TIC no tiene una matriz oficial: las fórmulas y las metas son las acordadas con la Unidad de TIC.">
            <SimpleGrid cols={{ base: 1, sm: 2, lg: 5 }}>
              {data?.indicadores.map((i) => <IndicadorCard key={i.clave} indicador={i} />)}
            </SimpleGrid>
          </SectionCard>
          {data && <ResumenGraficoTickets reporte={data} />}
          <SectionCard title="Por subárea de TIC"
            description="Las subáreas que atienden, aunque no hayan tenido casos. En rojo, lo que no alcanza su meta.">
            <SgthTable idAccessor="area" records={data?.por_area ?? []} columns={columnasPorArea(metas)} />
          </SectionCard>
          <SectionCard title="Por técnico asignado"
            description="Cada caso cuenta para el técnico asignado, aunque lo haya cerrado otro. También figuran los técnicos registrados sin tickets.">
            <SgthTable idAccessor="tecnico" records={data?.por_tecnico ?? []} columns={columnasPorTecnico(metas)} />
          </SectionCard>
          <SectionCard title="Por categoría" description="Lo que pidió el usuario, al abrir el ticket.">
            <SgthTable idAccessor="categoria" records={data?.por_categoria ?? []} columns={columnasPorCategoria(metas)} />
          </SectionCard>
          <SectionCard title="Por tipo de soporte"
            description="Lo que hizo TIC, según el técnico al resolver. «Sin clasificar», los resueltos antes de existir el tipo.">
            <SgthTable idAccessor="tipo_soporte" records={data?.por_tipo_soporte ?? []} columns={columnasPorTipoSoporte(metas)} />
          </SectionCard>
          <SectionCard title="Por problema frecuente"
            description="Los activos aparecen aunque nadie los haya usado. Si «Otro problema» crece, falta un botón.">
            <SgthTable idAccessor="problema" records={data?.por_problema ?? []} columns={columnasPorProblema(metas)} />
          </SectionCard>
        </Stack>
      </DataState>
    </>
  )
}
