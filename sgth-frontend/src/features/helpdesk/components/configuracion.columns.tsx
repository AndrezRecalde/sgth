import { Stack, Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { CountBadge, StatusBadge, TableActions, type TableAction } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { ETIQUETA_PRIORIDAD, TONO_PRIORIDAD } from '../constants/estados'
import { ETIQUETA_TIPO_SOPORTE } from '../constants/soporte'
import type { CategoriaTicketConfig, PrioridadTicket, ProblemaFrecuenteConfig, SlaRegla, TecnicoHelpdesk } from '../services/tipos'

type Acciones<T> = (registro: T) => TableAction[]

const accionesCol = <T,>(accionesDe: Acciones<T>): DataTableColumn<T> => ({
  accessor: 'acciones',
  title: '',
  width: 50,
  render: (r) => <TableActions actions={accionesDe(r)} />,
})

const horas = (h: number) => `${h.toLocaleString('es-EC', { maximumFractionDigits: 1 })} h`

export const columnasCategorias = (accionesDe: Acciones<CategoriaTicketConfig>): DataTableColumn<CategoriaTicketConfig>[] => [
  {
    accessor: 'nombre',
    title: 'Categoría',
    render: (c) => (
      <Stack gap={0}>
        <Text size="sm" fw={500}>{c.nombre}</Text>
        {c.descripcion && <Text size="xs" c="dimmed" lineClamp={1}>{c.descripcion}</Text>}
      </Stack>
    ),
  },
  { accessor: 'unidad_tic', title: 'La atiende', width: 220, render: (c) => c.unidad_tic ?? <Text size="sm" c="dimmed">Sin definir</Text> },
  // Lo que pasa al resolver: el tipo de soporte que sugiere (2026-12-19) y si
  // pide el equipo. En una columna: en dos, la tabla ya no cabía.
  // Consumibles está marcada de hardware, pero al resolver un pedido de
  // consumibles nunca se pide el equipo: decirlo aquí era falso.
  {
    accessor: 'tipo_soporte_sugerido', title: 'Al resolver', width: 200,
    render: (c) => (
      <Stack gap={0}>
        {c.tipo_soporte_sugerido
          ? <Text size="sm">Sugiere: {ETIQUETA_TIPO_SOPORTE[c.tipo_soporte_sugerido]}</Text>
          : <Text size="sm" c="dimmed">Sin sugerencia</Text>}
        {c.es_hardware && !c.es_consumibles && <Text size="xs" c="dimmed">Pide el equipo</Text>}
      </Stack>
    ),
  },
  { accessor: 'tickets_count', title: 'Tickets', width: 100, render: (c) => <CountBadge>{c.tickets_count}</CountBadge> },
  {
    accessor: 'activa',
    title: 'Estado',
    width: 120,
    render: (c) => <StatusBadge tone={c.activa ? 'success' : 'neutral'}>{c.activa ? 'Activa' : 'Inactiva'}</StatusBadge>,
  },
  accionesCol(accionesDe),
]

export const columnasProblemas = (accionesDe: Acciones<ProblemaFrecuenteConfig>): DataTableColumn<ProblemaFrecuenteConfig>[] => [
  {
    accessor: 'nombre',
    title: 'Problema',
    render: (p) => (
      <Stack gap={0}>
        <Text size="sm" fw={500}>{p.nombre}</Text>
        <Text size="xs" c="dimmed" lineClamp={1}>{p.descripcion}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'categoria',
    title: 'Categoría',
    width: 220,
    render: (p) => (
      <Stack gap={0}>
        <Text size="sm">{p.categoria ?? '—'}</Text>
        {p.categoria_activa
          ? p.unidad_tic && <Text size="xs" c="dimmed">{p.unidad_tic}</Text>
          : <Text size="xs" c={SEMANTIC_COLOR.warning}>Categoría inactiva: no se ofrece</Text>}
      </Stack>
    ),
  },
  // Para la revisión trimestral de TIC (pregunta 12).
  { accessor: 'tickets_recientes', title: 'Últimos 3 meses', width: 130, render: (p) => <CountBadge>{p.tickets_recientes}</CountBadge> },
  {
    accessor: 'prioridad',
    title: 'Prioridad',
    width: 110,
    render: (p) => <StatusBadge tone={TONO_PRIORIDAD[p.prioridad]}>{ETIQUETA_PRIORIDAD[p.prioridad]}</StatusBadge>,
  },
  {
    accessor: 'activo',
    title: 'Estado',
    width: 110,
    render: (p) => <StatusBadge tone={p.activo ? 'success' : 'neutral'}>{p.activo ? 'Activo' : 'Inactivo'}</StatusBadge>,
  },
  accionesCol(accionesDe),
]

/**
 * Una fila de la tabla del SLA: la regla guardada o, para una prioridad sin
 * regla general, el plazo por defecto que rige (`config/helpdesk.php`).
 */
export type FilaSla = {
  clave: string
  prioridad: PrioridadTicket
  categoria: string | null
  respuesta: number
  resolucion: number
  regla: SlaRegla | null
}

export const columnasSla = (accionesDe: Acciones<FilaSla>): DataTableColumn<FilaSla>[] => [
  {
    accessor: 'prioridad',
    title: 'Prioridad',
    width: 130,
    render: (f) => <StatusBadge tone={TONO_PRIORIDAD[f.prioridad]}>{ETIQUETA_PRIORIDAD[f.prioridad]}</StatusBadge>,
  },
  { accessor: 'categoria', title: 'Se aplica a', render: (f) => f.categoria ?? 'Todas las categorías' },
  { accessor: 'respuesta', title: 'Primera respuesta', width: 160, render: (f) => horas(f.respuesta) },
  { accessor: 'resolucion', title: 'Resolución', width: 130, render: (f) => horas(f.resolucion) },
  {
    accessor: 'origen',
    title: 'Origen',
    width: 140,
    render: (f) => <StatusBadge tone={f.regla ? 'info' : 'neutral'}>{f.regla ? 'Fijado por TIC' : 'Por defecto'}</StatusBadge>,
  },
  accionesCol(accionesDe),
]

export const columnasTecnicos = (accionesDe: Acciones<TecnicoHelpdesk>): DataTableColumn<TecnicoHelpdesk>[] => [
  {
    accessor: 'nombre',
    title: 'Técnico',
    render: (t) => (
      <Stack gap={0}>
        <Text size="sm" fw={500}>{t.nombre ?? '—'}</Text>
        {t.usuario_ti && <Text size="xs" c="dimmed">{t.usuario_ti}</Text>}
      </Stack>
    ),
  },
  { accessor: 'unidad_tic', title: 'Subunidad de TIC', width: 240, render: (t) => t.unidad_tic ?? '—' },
  {
    accessor: 'estado',
    title: 'Estado',
    width: 120,
    render: (t) => <StatusBadge tone={t.estado ? 'success' : 'neutral'}>{t.estado ? 'Atiende' : 'Pausado'}</StatusBadge>,
  },
  accionesCol(accionesDe),
]
