'use client'

import { Button, Collapse, Group, Select, Stack, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { useDisclosure } from '@mantine/hooks'
import { IconAdjustmentsHorizontal } from '@tabler/icons-react'
import { Toolbar } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useMobileBreakpoint } from '@/hooks/useMobileBreakpoint'
import { fromDateValueOrNull, toDateValue } from '@/lib/fecha'
import { useCatalogosHelpdesk } from '../hooks/useTickets'
import type { FiltrosTickets, PrioridadTicket } from '../services/tipos'

type Filtros = Omit<FiltrosTickets, 'vista' | 'search'>

const TIPOS_BANDEJA: { value: NonNullable<FiltrosTickets['tipo']>; label: string }[] = [
  { value: 'atencion', label: 'Atención a usuarios' },
  { value: 'actividad_relevante', label: 'Actividades relevantes' },
]

interface Props {
  busqueda: string
  onBusqueda: (v: string) => void
  filtros: Filtros
  onCambiar: (c: Partial<FiltrosTickets>) => void
}

/**
 * Los filtros de la bandeja de la mesa de ayuda. En el teléfono, el buscador
 * a la vista y los demás tras «Filtros», como en el Expediente: los cinco
 * campos en columna ocupaban media pantalla antes de la primera fila
 * (prueba funcional de Tecnologías). En escritorio caben en una fila. Desde el
 * 2026-12-12, también el rango por fecha de apertura.
 */
export function BandejaTicketsFiltros({ busqueda, onBusqueda, filtros, onCambiar }: Props) {
  const compacto = useContainedInput('sm')
  const { hasPermiso } = useAuth()
  const { isMobile } = useMobileBreakpoint()
  const [abierto, { toggle }] = useDisclosure(false)
  const { data: catalogos } = useCatalogosHelpdesk()
  const opciones = (lista: { id: number; nombre: string }[]) => lista.map((x) => ({ value: String(x.id), label: x.nombre }))
  const puestos = [filtros.tipo, filtros.unidad_tic_id, filtros.categoria_id, filtros.prioridad, filtros.tecnico_id, filtros.desde, filtros.hasta]
    .filter((v) => v !== undefined).length

  const buscador = (
    <TextInput label="Buscar" placeholder="Folio, asunto o servidor" {...compacto}
      value={busqueda} onChange={(e) => onBusqueda(e.currentTarget.value)} />
  )
  const demas = (
    <>
      {/* La atención a usuarios o lo que encargó el Jefe de TIC (2026-12-14). */}
      <Select label="Tipo" placeholder="Todos" clearable data={TIPOS_BANDEJA} {...compacto}
        value={filtros.tipo ?? null} onChange={(v) => onCambiar({ tipo: TIPOS_BANDEJA.find((t) => t.value === v)?.value })} />
      <Select label="Área de TIC" placeholder="Todas" clearable data={opciones(catalogos?.subunidades ?? [])} {...compacto}
        value={filtros.unidad_tic_id ? String(filtros.unidad_tic_id) : null} onChange={(v) => onCambiar({ unidad_tic_id: v ? Number(v) : undefined })} />
      <Select label="Categoría" placeholder="Todas" clearable data={opciones(catalogos?.categorias ?? [])} {...compacto}
        value={filtros.categoria_id ? String(filtros.categoria_id) : null} onChange={(v) => onCambiar({ categoria_id: v ? Number(v) : undefined })} />
      <Select label="Prioridad" placeholder="Todas" clearable {...compacto}
        data={(catalogos?.prioridades ?? []).map((p) => ({ value: p.valor, label: p.etiqueta }))}
        value={filtros.prioridad ?? null}
        onChange={(v) => onCambiar({ prioridad: catalogos?.prioridades.find((p) => p.valor === v)?.valor as PrioridadTicket | undefined })} />
      {hasPermiso('ver-tickets-todos') && (
        <Select label="Técnico" placeholder="Todos" clearable searchable data={opciones(catalogos?.tecnicos ?? [])} {...compacto}
          value={filtros.tecnico_id ? String(filtros.tecnico_id) : null} onChange={(v) => onCambiar({ tecnico_id: v ? Number(v) : undefined })} />
      )}
      {/* Por fecha de apertura, los dos días incluidos. */}
      <Group gap="sm" wrap="nowrap" align="flex-end">
        <DatePickerInput label="Abierto desde" placeholder="Sin límite" valueFormat="DD/MM/YYYY" clearable {...compacto}
          maxDate={toDateValue(filtros.hasta) ?? undefined}
          value={toDateValue(filtros.desde)} onChange={(d) => onCambiar({ desde: fromDateValueOrNull(d ?? null) ?? undefined })}
          style={{ minWidth: 140 }} />
        <DatePickerInput label="Hasta" placeholder="Sin límite" valueFormat="DD/MM/YYYY" clearable {...compacto}
          minDate={toDateValue(filtros.desde) ?? undefined}
          value={toDateValue(filtros.hasta)} onChange={(d) => onCambiar({ hasta: fromDateValueOrNull(d ?? null) ?? undefined })}
          style={{ minWidth: 140 }} />
      </Group>
    </>
  )

  if (!isMobile) {
    return <Toolbar>{buscador}{demas}</Toolbar>
  }

  return (
    <Stack gap="sm">
      <Toolbar actions={(
        <Button variant={puestos > 0 ? 'light' : 'default'} leftSection={<IconAdjustmentsHorizontal size={16} />} onClick={toggle}>
          {puestos > 0 ? `Filtros (${puestos})` : 'Filtros'}
        </Button>
      )}>
        {buscador}
      </Toolbar>
      <Collapse expanded={abierto}>
        <Toolbar>{demas}</Toolbar>
      </Collapse>
    </Stack>
  )
}
