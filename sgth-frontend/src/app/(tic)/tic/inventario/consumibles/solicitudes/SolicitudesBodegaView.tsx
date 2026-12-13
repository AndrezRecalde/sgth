'use client'

import { useState } from 'react'
import { Button, Select, TextInput } from '@mantine/core'
import { useDebouncedValue } from '@mantine/hooks'
import { IconFileInvoice } from '@tabler/icons-react'
import { DataState, MotivoModal, PAGINACION_ES, PageHeader, PageShell, SgthTable, Toolbar } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { useContainedInput } from '@/hooks/useContainedInput'
import { DespacharSolicitudModal } from '@/features/consumibles-ti/components/DespacharSolicitudModal'
import { columnasSolicitudes } from '@/features/consumibles-ti/components/solicitudes.columns'
import { ESTADO_SOLICITUD } from '@/features/consumibles-ti/constants/consumibles'
import { useSolicitudMutations, useSolicitudes } from '@/features/consumibles-ti/hooks/useSolicitudes'
import type { EstadoSolicitud, SolicitudBodega } from '@/features/consumibles-ti/services/solicitudesService'

const RETARDO_BUSQUEDA_MS = 300

const ESTADOS = (Object.keys(ESTADO_SOLICITUD) as EstadoSolicitud[]).map((e) => ({ value: e, label: ESTADO_SOLICITUD[e].etiqueta }))

/**
 * Las solicitudes de materiales informáticos a bodega (fase 5.4c): se imprimen
 * para las firmas y, cuando Bodega despacha, se anota lo despachado, que es la
 * entrega. Desde el 2026-12-12 se generan solo desde un ticket «Consumibles»,
 * para que quede quién la pidió: aquí ya no se crean. El técnico ve las de sus
 * tickets (lo filtra el backend) y anota su despacho; anular es del control.
 */
export function SolicitudesBodegaView() {
  const { hasPermiso } = useAuth()
  const gestiona = hasPermiso('gestionar-inventario-ti')
  const opera = gestiona || hasPermiso('operar-inventario-ti')
  // Lo mismo que filtra el backend: el técnico ve solo las de sus tickets. Su
  // lista vacía no quiere decir que no haya solicitudes (2026-12-13).
  const soloLasSuyas = opera && !gestiona
  const compacto = useContainedInput('sm')
  const [page, setPage] = useState(1)
  const [estado, setEstado] = useState<EstadoSolicitud | undefined>(undefined)
  const [busqueda, setBusqueda] = useState('')
  const [search] = useDebouncedValue(busqueda.trim(), RETARDO_BUSQUEDA_MS)
  const [despachando, setDespachando] = useState<SolicitudBodega | null>(null)
  const [anulando, setAnulando] = useState<SolicitudBodega | null>(null)

  const filtros = { estado, ...(search.length >= 2 ? { search } : {}) }
  const { data, isLoading, error } = useSolicitudes(filtros, page)
  const { anular, pdf } = useSolicitudMutations()
  const hayFiltros = !!estado || busqueda.trim() !== ''

  return (
    <PageShell>
      <PageHeader
        title="Solicitudes a bodega"
        description="Lo que TIC le pide a Bodega para un servidor desde un ticket «Consumibles»: se imprime para las firmas y lo despachado es la entrega"
      />
      <Toolbar actions={hayFiltros ? <Button variant="subtle" onClick={() => { setEstado(undefined); setBusqueda(''); setPage(1) }}>Quitar los filtros</Button> : undefined}>
        <TextInput label="Buscar" placeholder="Servidor, equipo o número" {...compacto}
          value={busqueda} onChange={(e) => { setBusqueda(e.currentTarget.value); setPage(1) }} />
        <Select label="Estado" placeholder="Todos" data={ESTADOS} clearable {...compacto}
          value={estado ?? null} onChange={(v) => { setEstado(ESTADOS.find((e) => e.value === v)?.value); setPage(1) }} />
      </Toolbar>
      <DataState loading={isLoading} error={error} empty={!data?.data.length} page={page}
        emptyProps={hayFiltros
          ? {
              icon: IconFileInvoice,
              title: soloLasSuyas ? 'Ninguna solicitud de sus tickets con estos filtros' : 'Ninguna solicitud con estos filtros',
              description: 'Quite algún filtro para ver más.',
            }
          : soloLasSuyas
            ? {
                icon: IconFileInvoice,
                title: 'No hay solicitudes de sus tickets',
                description: 'Aquí aparecen las que se generan, con «Generar solicitud», desde los tickets «Consumibles» que tiene a su nombre.',
              }
            : {
                icon: IconFileInvoice,
                title: 'Todavía no hay solicitudes a bodega',
                description: 'Se generan desde un ticket «Consumibles», con «Generar solicitud». Un pedido por teléfono o en persona lo registran como ticket el jefe de TIC o el coordinador.',
              }}>
        <SgthTable
          {...PAGINACION_ES}
          records={data?.data ?? []}
          columns={columnasSolicitudes({
            onPdf: (s) => pdf.mutate({ id: s.id, codigo: s.codigo }),
            onDespachar: opera ? setDespachando : undefined,
            onAnular: gestiona ? setAnulando : undefined,
          })}
          totalRecords={data?.total ?? 0}
          recordsPerPage={15}
          page={page}
          onPageChange={setPage}
          minHeight={200}
        />
      </DataState>

      <DespacharSolicitudModal solicitud={despachando} onClose={() => setDespachando(null)} />
      <MotivoModal
        opened={!!anulando}
        onClose={() => setAnulando(null)}
        title="Anular solicitud"
        descripcion={anulando && <>La solicitud <b>{anulando.codigo}</b> queda anulada: ya no se despacha.</>}
        confirmLabel="Anular"
        destructiva
        placeholder="Ej.: Se pidió el tóner equivocado"
        cargando={anular.isPending}
        onConfirm={(motivo) => anulando && anular.mutate({ id: anulando.id, motivo }, { onSuccess: () => setAnulando(null) })}
      />
    </PageShell>
  )
}
