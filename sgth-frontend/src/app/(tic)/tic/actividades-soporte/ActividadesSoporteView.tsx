'use client'

import { useState } from 'react'
import { Button, Group, Select, SimpleGrid } from '@mantine/core'
import { IconFileSpreadsheet, IconFileTypePdf, IconHeadset, IconListCheck, IconPackages, IconTool } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, PageHeader, PageShell, SgthTable, StatCard, Toolbar } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { useContainedInput } from '@/hooks/useContainedInput'
import { hoyIso } from '@/lib/fecha'
import { IndicadoresCalidad } from '@/features/actividades-soporte/components/IndicadoresCalidad'
import { columnasActividades } from '@/features/actividades-soporte/components/actividades.columns'
import { TIPOS_ACTIVIDAD } from '@/features/actividades-soporte/constants/actividades'
import { useActividadesSoporte, useDescargaActividades, useTecnicosActividades } from '@/features/actividades-soporte/hooks/useActividadesSoporte'
import type { FiltrosActividadesSoporte, TipoActividadSoporte } from '@/features/actividades-soporte/services/actividadesSoporteService'
import { RangoFechas } from '@/features/reportes-tic/components/RangoFechas'

const POR_PAGINA = 25
/** Lo que no es ticket ni mantenimiento, en una sola tarjeta con su desglose. */
const OTROS: TipoActividadSoporte[] = ['entrega', 'recepcion', 'consumible', 'baja', 'constatacion']

/**
 * Las actividades de soporte técnico en un rango de fechas (2026-12-11): lo
 * que el sistema registró al hacer el trabajo, sin anotarlo dos veces. Cada
 * técnico ve las suyas; el jefe de TIC y el coordinador eligen a cualquiera.
 * Se descarga en Excel o en PDF firmado, para el jefe inmediato.
 */
export function ActividadesSoporteView() {
  const { usuario, hasPermiso } = useAuth()
  const compacto = useContainedInput('sm')
  const veTodos = hasPermiso('ver-actividades-soporte-todos')
  const [filtros, setFiltros] = useState<FiltrosActividadesSoporte>(() => ({ desde: `${hoyIso().slice(0, 8)}01`, hasta: hoyIso(), tecnico_id: null }))
  const [page, setPage] = useState(1)
  const { data, isLoading, error } = useActividadesSoporte(filtros)
  const { data: tecnicos = [] } = useTecnicosActividades(veTodos)
  const descarga = useDescargaActividades()
  const pendiente = descarga.isPending ? descarga.variables?.formato : null

  const cambiar = (c: Partial<FiltrosActividadesSoporte>) => { setFiltros((f) => ({ ...f, ...c })); setPage(1) }
  const filas = (data?.actividades ?? []).map((a, clave) => ({ ...a, clave }))
  const r = data?.resumen
  const otros = OTROS.reduce((n, t) => n + (r?.[t] ?? 0), 0)
  const desglose = TIPOS_ACTIVIDAD.filter((t) => OTROS.includes(t.tipo) && (r?.[t.tipo] ?? 0) > 0)
    .map((t) => `${r?.[t.tipo]} ${t.etiqueta.toLowerCase()}`).join(' · ')
  const propio = !filtros.tecnico_id || filtros.tecnico_id === usuario?.id

  return (
    <PageShell>
      <PageHeader
        title={veTodos ? 'Actividades de soporte' : 'Mis actividades de soporte'}
        description="Lo que quedó registrado al hacer el trabajo: tickets resueltos, mantenimientos, préstamos, consumibles, bajas y constataciones"
      />

      <Toolbar actions={(
        <Group gap="xs">
          {(['excel', 'pdf'] as const).map((formato) => (
            <Button key={formato} variant="light" disabled={!data || !!pendiente} loading={pendiente === formato}
              leftSection={formato === 'excel' ? <IconFileSpreadsheet size={16} /> : <IconFileTypePdf size={16} />}
              onClick={() => descarga.mutate({ filtros, formato })}>
              {formato === 'excel' ? 'Excel' : 'PDF firmado'}
            </Button>
          ))}
        </Group>
      )}>
        <RangoFechas rango={filtros} onChange={(rango) => cambiar(rango)} />
        {veTodos && (
          <Select label="Técnico" placeholder="Usted" searchable clearable {...compacto}
            data={tecnicos.map((t) => ({ value: String(t.id), label: t.nombre }))}
            value={filtros.tecnico_id ? String(filtros.tecnico_id) : null}
            onChange={(v) => cambiar({ tecnico_id: v ? Number(v) : null })} />
        )}
      </Toolbar>

      <SimpleGrid cols={{ base: 2, md: 4 }}>
        <StatCard label="Actividades" value={filas.length} icon={IconListCheck} loading={isLoading}
          hint={propio ? 'Las suyas en el rango' : data?.tecnico.nombre} />
        <StatCard label="Tickets resueltos" value={r?.ticket ?? 0} icon={IconHeadset} loading={isLoading} />
        <StatCard label="Mantenimientos" value={r?.mantenimiento ?? 0} icon={IconTool} loading={isLoading} />
        <StatCard label="Préstamos, consumibles y más" value={otros} icon={IconPackages} loading={isLoading}
          hint={desglose || undefined} />
      </SimpleGrid>

      <IndicadoresCalidad datos={data?.indicadores} loading={isLoading} />

      <DataState loading={isLoading} error={error} empty={filas.length === 0} page={page}
        emptyProps={{ icon: IconListCheck, title: 'Sin actividades en el rango', description: 'Elija otro rango de fechas.' }}>
        <SgthTable {...PAGINACION_ES} idAccessor="clave" columns={columnasActividades}
          records={filas.slice((page - 1) * POR_PAGINA, page * POR_PAGINA)}
          totalRecords={filas.length} recordsPerPage={POR_PAGINA} page={page} onPageChange={setPage} minHeight={200} />
      </DataState>
    </PageShell>
  )
}
