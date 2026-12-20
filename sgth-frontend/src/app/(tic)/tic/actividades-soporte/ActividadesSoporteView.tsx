'use client'

import { useState } from 'react'
import { Button, Group, Select, SimpleGrid } from '@mantine/core'
import { IconClipboardText, IconFileSpreadsheet, IconFileTypePdf, IconHeadset, IconListCheck, IconPackages, IconTool } from '@tabler/icons-react'
import { DataState, PAGINACION_ES, PageHeader, PageShell, SgthTable, StatCard, Toolbar } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { useContainedInput } from '@/hooks/useContainedInput'
import { hoyIso } from '@/lib/fecha'
import { IndicadoresCalidad } from '@/features/actividades-soporte/components/IndicadoresCalidad'
import { columnasActividades } from '@/features/actividades-soporte/components/actividades.columns'
import { useActividadesSoporte, useDescargaActividades, useTecnicosActividades } from '@/features/actividades-soporte/hooks/useActividadesSoporte'
import type { FiltrosActividadesSoporte } from '@/features/actividades-soporte/services/actividadesSoporteService'
import { otrasActividades } from '@/features/actividades-soporte/utils/otrasActividades'
import { RangoFechas } from '@/features/reportes-tic/components/RangoFechas'

const POR_PAGINA = 25

/**
 * Las actividades de soporte técnico en un rango de fechas (2026-12-11): lo
 * que el sistema registró al hacer el trabajo, sin anotarlo dos veces. Desde
 * el 2026-12-14, también las actividades relevantes que encargó el Jefe de TIC. Cada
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
  const otros = otrasActividades(r)
  const propio = !filtros.tecnico_id || filtros.tecnico_id === usuario?.id

  return (
    <PageShell>
      <PageHeader
        title={veTodos ? 'Actividades de soporte' : 'Mis actividades de soporte'}
        description="Lo que quedó registrado al hacer el trabajo: tickets resueltos, actividades relevantes, mantenimientos, préstamos, consumibles, bajas, constataciones y escalamientos al proveedor"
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

      {/* Por el ancho del contenedor, no de la ventana (2026-12-14): cada
          tarjeta pide unos 220 px para que «MANTENIMIENTOS» no quede bajo su
          icono, y el menú lateral cambia lo que queda para la fila. */}
      <SimpleGrid type="container" cols={{ base: 1, '460px': 2, '700px': 3, '1170px': 5 }}>
        <StatCard label="Actividades" value={filas.length} icon={IconListCheck} loading={isLoading}
          hint={propio ? 'Las suyas en el rango' : data?.tecnico.nombre} />
        <StatCard label="Tickets resueltos" value={r?.ticket ?? 0} icon={IconHeadset} loading={isLoading} />
        <StatCard label="Actividades relevantes" value={r?.actividad ?? 0} icon={IconClipboardText} loading={isLoading}
          hint="Encargadas por el Jefe de TIC" />
        {/* Los de un ticket van en su fila (2026-12-14): aquí, los de campañas y los sueltos. */}
        <StatCard label="Mantenimientos" value={r?.mantenimiento ?? 0} icon={IconTool} loading={isLoading}
          hint="De campañas y sueltos" />
        <StatCard label="Préstamos, consumibles y más" value={otros.total} icon={IconPackages} loading={isLoading}
          hint={otros.desglose || undefined} />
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
