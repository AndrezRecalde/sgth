'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { Button, Group, Tabs } from '@mantine/core'
import { useDebouncedValue } from '@mantine/hooks'
import { IconClipboardText, IconHeadset, IconPlus } from '@tabler/icons-react'
import { CountBadge, DataState, PAGINACION_ES, PageHeader, PageShell, SgthTable } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useAuth } from '@/hooks/useAuth'
import { BandejaTicketsFiltros } from '@/features/helpdesk/components/BandejaTicketsFiltros'
import { RegistrarActividadModal } from '@/features/helpdesk/components/RegistrarActividadModal'
import { RegistrarTicketModal } from '@/features/helpdesk/components/RegistrarTicketModal'
import { columnasBandejaTickets } from '@/features/helpdesk/components/ticketsTic.columns'
import { useCatalogosHelpdesk, useTickets } from '@/features/helpdesk/hooks/useTickets'
import { useResumenTickets } from '@/features/helpdesk/hooks/useTicketsTic'
import type { FiltrosTickets, ResumenTickets, VistaBandejaTickets } from '@/features/helpdesk/services/tipos'

const PESTANAS: { value: VistaBandejaTickets; label: string; tono?: 'warning' | 'danger' }[] = [
  { value: 'sin_asignar', label: 'Sin asignar', tono: 'warning' },
  { value: 'mios', label: 'Mis tickets' },
  { value: 'en_curso', label: 'En curso' },
  // Escalados al proveedor de un contrato (2026-12-19): primero los que su administrador no ha recibido.
  { value: 'proveedor', label: 'Proveedor' },
  { value: 'vencidos', label: 'Vencidos', tono: 'danger' },
  { value: 'resueltos', label: 'Por confirmar' },
  { value: 'cerrados', label: 'Cerrados' },
]

/** En «Mis tickets» quien los atiende es uno mismo: sin la columna «Lo atiende». */
const COLUMNAS_MIOS = columnasBandejaTickets.filter((c) => c.accessor !== 'tecnico')

/**
 * La bandeja de la mesa de ayuda: lo que nadie tiene, lo propio, lo que ya
 * tiene técnico y sigue en curso (sin repetir lo sin asignar, 2026-11-06), lo
 * vencido y lo resuelto que espera al usuario. Con la mesa de ayuda
 * centralizada (2026-11-06) el técnico ve solo lo que le asignaron: «Sin
 * asignar» y «Registrar ticket» son de quien reparte, el coordinador y el jefe.
 * «Actividad relevante» (2026-12-14) es de quien atiende: lo que el Jefe de TIC
 * le pidió de palabra, por correo o por memorando. Al propio jefe no se le
 * ofrece. «Proveedor» (2026-12-19) reúne los escalados al proveedor que cada
 * uno ve: los suyos, y al administrador, los de sus contratos.
 */
export function BandejaTicketsView() {
  const router = useRouter()
  const { hasPermiso } = useAuth()
  const reparte = hasPermiso('asignar-ticket')
  const pestanas = PESTANAS.filter((p) => reparte || p.value !== 'sin_asignar')
  const { data: resumen } = useResumenTickets()
  const [vista, setVista] = useState<VistaBandejaTickets>(reparte ? 'sin_asignar' : 'mios')
  const [filtros, setFiltros] = useState<Omit<FiltrosTickets, 'vista' | 'search'>>({})
  const [busqueda, setBusqueda] = useState('')
  const [search] = useDebouncedValue(busqueda.trim(), 300)
  const [page, setPage] = useState(1)
  const [registrar, setRegistrar] = useState(false)
  const [actividad, setActividad] = useState(false)
  const { data: catalogos } = useCatalogosHelpdesk()
  const registraTickets = hasPermiso('registrar-ticket-a-nombre')
  const registraActividades = hasPermiso('gestionar-tickets') && !catalogos?.jefe_tic?.es_usted

  const { data, isLoading, error } = useTickets({ ...filtros, vista, ...(search.length >= 2 ? { search } : {}) }, page)
  const cambiar = (c: Partial<FiltrosTickets>) => { setFiltros((f) => ({ ...f, ...c })); setPage(1) }
  const contador = (v: VistaBandejaTickets) => (v !== 'cerrados' && resumen ? resumen[v as keyof ResumenTickets] : 0)

  return (
    <PageShell>
      <PageHeader
        title="Mesa de ayuda"
        description="Los pedidos de ayuda de los servidores: repartir, atender y resolver dentro del SLA"
        actions={registraTickets || registraActividades ? (
          <Group gap="xs">
            {registraActividades && (
              <Button variant={registraTickets ? 'default' : 'light'} leftSection={<IconClipboardText size={16} />} onClick={() => setActividad(true)}>
                Actividad relevante
              </Button>
            )}
            {registraTickets && <Button variant="light" leftSection={<IconPlus size={16} />} onClick={() => setRegistrar(true)}>Registrar ticket</Button>}
          </Group>
        ) : undefined}
      />
      <Tabs value={vista} onChange={(v) => { setVista(pestanas.find((p) => p.value === v)?.value ?? pestanas[0].value); setPage(1) }}>
        <Tabs.List>
          {pestanas.map((p) => (
            <Tabs.Tab key={p.value} value={p.value}
              rightSection={contador(p.value) > 0 ? <CountBadge tone={p.tono ?? 'neutral'} destacado={p.tono !== undefined}>{contador(p.value)}</CountBadge> : undefined}>
              {p.label}
            </Tabs.Tab>
          ))}
        </Tabs.List>
      </Tabs>
      <BandejaTicketsFiltros busqueda={busqueda} onBusqueda={(v) => { setBusqueda(v); setPage(1) }} filtros={filtros} onCambiar={cambiar} />
      <DataState
        loading={isLoading}
        error={error}
        empty={!data?.data.length}
        page={page}
        emptyProps={{ icon: IconHeadset, title: 'No hay tickets aquí', description: 'Pruebe otra pestaña o quite los filtros.' }}
      >
        <SgthTable {...PAGINACION_ES} records={data?.data ?? []} columns={vista === 'mios' ? COLUMNAS_MIOS : columnasBandejaTickets}
          totalRecords={data?.total ?? 0} recordsPerPage={15} page={page} onPageChange={setPage} minHeight={200}
          onRowClick={({ record }) => router.push(ROUTES.TIC.TICKET(record.id))} />
      </DataState>

      <RegistrarTicketModal opened={registrar} onClose={() => setRegistrar(false)} onCreado={(t) => router.push(ROUTES.TIC.TICKET(t.id))} />
      <RegistrarActividadModal opened={actividad} onClose={() => setActividad(false)} onCreado={(t) => router.push(ROUTES.TIC.TICKET(t.id))} />
    </PageShell>
  )
}
