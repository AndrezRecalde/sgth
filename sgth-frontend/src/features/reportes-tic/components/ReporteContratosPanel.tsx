'use client'

import { useState } from 'react'
import { Select, SimpleGrid, Stack, Text } from '@mantine/core'
import { IconCircleCheck, IconClockHour4, IconFileDescription, IconFileOff } from '@tabler/icons-react'
import { DataState, SectionCard, SgthTable, StatCard, Toolbar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { formatFecha, hoyIso } from '@/lib/fecha'
import { plural } from '@/lib/plural'
import { useContratosDelReporte, useReporteTic } from '../hooks/useReportesTic'
import { DescargasReporte } from './DescargasReporte'
import { RangoFechas, type Rango } from './RangoFechas'
import { columnasContratos, columnasRequerimientos, diasHabiles, numeroDeDias } from './contratos.columns'

/**
 * Los requerimientos al proveedor por contrato (PR E): cuántos hubo, cuántos
 * resolvió, cuántos no cubrió y cuántos días tardó, para el informe de
 * cumplimiento del administrador. Entran los escalados en el período; quien no
 * ve toda la mesa solo elige los contratos que administra (D18).
 */
export function ReporteContratosPanel() {
  const compacto = useContainedInput('sm')
  const [rango, setRango] = useState<Rango>(() => ({ desde: `${hoyIso().slice(0, 8)}01`, hasta: hoyIso() }))
  const [contrato, setContrato] = useState<string | null>(null)
  const disponibles = useContratosDelReporte()
  const parametros = { ...rango, contrato_vigencia_id: contrato }
  const { data, isLoading, error } = useReporteTic('contratos', parametros)
  const t = data?.totales
  const opciones = (disponibles.data ?? []).map((c) => ({ value: String(c.id), label: `${c.proceso}${c.vigente ? '' : ' (vencido)'}` }))
  const proveedorDe = (id: string) => disponibles.data?.find((c) => String(c.id) === id)?.proveedor
  const elegido = contrato !== null ? data?.contratos[0] : undefined

  return (
    <>
      <Toolbar actions={<DescargasReporte reporte="contratos" parametros={parametros} disabled={!data} />}>
        <RangoFechas rango={rango} onChange={setRango} />
        <Select label="Contrato" placeholder="Todos" data={opciones} clearable searchable {...compacto}
          style={{ minWidth: 240 }} value={contrato} onChange={setContrato}
          renderOption={({ option }) => (
            <Stack gap={0}>
              <Text size="sm">{option.label}</Text>
              <Text size="xs" c="dimmed">{proveedorDe(option.value)}</Text>
            </Stack>
          )} />
      </Toolbar>

      <SimpleGrid cols={{ base: 1, xs: 2, md: 4 }}>
        <StatCard label="Requerimientos" value={t?.requerimientos ?? 0} icon={IconFileDescription} loading={isLoading}
          hint={t ? `${t.en_curso} en curso · ${plural(t.devueltos, 'devuelto', 'devueltos')} a TIC` : undefined} />
        <StatCard label="Resueltos por el proveedor" value={t?.resueltos ?? 0} icon={IconCircleCheck} loading={isLoading}
          hint={t ? `${plural(t.atendidos, 'atendido', 'atendidos')} · ${plural(t.reemplazados, 'reemplazado', 'reemplazados')}` : undefined} />
        <StatCard label="No cubiertos o sin arreglo" value={t ? t.no_cubiertos + t.sin_arreglo : 0} icon={IconFileOff} loading={isLoading}
          hint={t ? `${plural(t.no_cubiertos, 'no cubierto', 'no cubiertos')} · ${t.sin_arreglo} sin arreglo` : undefined} />
        <StatCard label="Días del proveedor" value={numeroDeDias(t?.dias_promedio ?? null)} icon={IconClockHour4} loading={isLoading}
          hint={t && t.dias_promedio !== null ? `Promedio · ${diasHabiles(t.dias_habiles_promedio)} · máximo ${t.dias_maximo}` : 'Promedio de los que respondió'} />
      </SimpleGrid>

      <DataState loading={isLoading} error={error} empty={!data?.requerimientos.length && !data?.contratos.length}
        emptyProps={{ icon: IconFileDescription, title: 'Sin requerimientos en el período', description: 'Elija otro rango de fechas o de contrato.' }}>
        <Stack gap="md">
          {contrato === null && (
            <SectionCard title="Por contrato" description="Los contratos que tuvieron requerimientos en el período.">
              <SgthTable idAccessor="id" records={data?.contratos ?? []} columns={columnasContratos} />
            </SectionCard>
          )}
          <SectionCard title="Requerimientos" description={elegido
            ? [elegido.tipo, elegido.proveedor, `vigencia del ${formatFecha(elegido.fecha_inicio)} al ${formatFecha(elegido.fecha_fin)}`,
              elegido.administrador && `administra ${elegido.administrador}`].filter(Boolean).join(' · ')
            : 'Cada vez que TIC escaló un ticket al proveedor, del más antiguo al más reciente.'}>
            <SgthTable idAccessor="id" records={data?.requerimientos ?? []} columns={columnasRequerimientos(contrato === null)}
              noRecordsText="No se escaló ningún ticket en el período." />
          </SectionCard>
          <Text size="xs" c="dimmed">
            Los días van desde la fecha del requerimiento al proveedor —o desde que el administrador lo recibió, si no se
            imprimió— hasta la fecha en que el proveedor atendió. Los hábiles no cuentan fines de semana ni feriados
            institucionales. Los que siguen con el proveedor cuentan hasta hoy y no entran en el promedio.
          </Text>
        </Stack>
      </DataState>
    </>
  )
}
