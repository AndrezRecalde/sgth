import { Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import type { CifrasTickets, ReporteTickets } from '../services/reportesTicService'
import { debajoDeMeta } from '../utils/indicadores'

type Metas = ReporteTickets['metas'] | undefined

/** Con punto decimal, como el resto del sistema; sin decimales si es entero. */
const numero = (v: number | null, sufijo = '') => (v === null ? '—' : `${Number.isInteger(v) ? v : v.toFixed(1)}${sufijo}`)

/** Una cifra que tiene meta: en rojo si no la alcanza (2026-12-11). */
const conMeta = (texto: string, bajo: boolean) => (
  <Text size="sm" fw={bajo ? 600 : undefined} c={bajo ? SEMANTIC_COLOR.danger : undefined}>{texto}</Text>
)

/**
 * Las columnas de cifras de la mesa de ayuda, para subáreas, técnicos,
 * categorías y problemas. La eficiencia del desempeño es lo resuelto dentro
 * del plazo del SLA (`cumplimiento_sla`).
 */
const cifras = <T extends CifrasTickets>(metas: Metas): DataTableColumn<T>[] => [
  { accessor: 'abiertos', title: 'Recibidos', width: 100 },
  { accessor: 'resueltos', title: 'Resueltos', width: 100 },
  { accessor: 'eficacia', title: 'Eficacia', width: 95, render: (c) => conMeta(numero(c.eficacia, ' %'), debajoDeMeta(c.eficacia, metas?.eficacia)) },
  {
    accessor: 'cumplimiento_sla',
    title: 'Eficiencia',
    width: 100,
    render: (c) => conMeta(numero(c.cumplimiento_sla, ' %'), debajoDeMeta(c.cumplimiento_sla, metas?.eficiencia)),
  },
  {
    accessor: 'efectividad',
    title: 'Efectividad',
    width: 105,
    render: (c) => conMeta(numero(c.efectividad, ' %'), debajoDeMeta(c.efectividad, metas?.efectividad)),
  },
  { accessor: 'reabiertos', title: 'Reabiertos', width: 100 },
  { accessor: 'horas_asignacion', title: 'Hasta asignar', width: 120, render: (c) => numero(c.horas_asignacion, ' h') },
  { accessor: 'horas_resolucion', title: 'Tiempo', width: 100, render: (c) => numero(c.horas_resolucion, ' h') },
  {
    accessor: 'satisfaccion',
    title: 'Satisfacción',
    width: 120,
    render: (c) => (c.encuestas ? conMeta(`${numero(c.satisfaccion)} (${c.encuestas})`, debajoDeMeta(c.satisfaccion, metas?.satisfaccion)) : '—'),
  },
  {
    accessor: 'satisfaccion_alta',
    title: 'Notas 4 y 5',
    width: 110,
    render: (c) => conMeta(numero(c.satisfaccion_alta, ' %'), debajoDeMeta(c.satisfaccion_alta, metas?.satisfaccion_alta)),
  },
]

type PorArea = ReporteTickets['por_area'][number]
type PorTecnico = ReporteTickets['por_tecnico'][number]
type PorCategoria = ReporteTickets['por_categoria'][number]
type PorTipoSoporte = ReporteTickets['por_tipo_soporte'][number]
type PorProblema = ReporteTickets['por_problema'][number]

export const columnasPorArea = (metas: Metas): DataTableColumn<PorArea>[] => [
  { accessor: 'area', title: 'Subárea' },
  ...cifras<PorArea>(metas),
]

export const columnasPorTecnico = (metas: Metas): DataTableColumn<PorTecnico>[] => [
  { accessor: 'tecnico', title: 'Técnico' },
  ...cifras<PorTecnico>(metas),
  { accessor: 'en_curso', title: 'En curso hoy', width: 120 },
]

export const columnasPorCategoria = (metas: Metas): DataTableColumn<PorCategoria>[] => [
  { accessor: 'categoria', title: 'Categoría' },
  ...cifras<PorCategoria>(metas),
]

export const columnasPorTipoSoporte = (metas: Metas): DataTableColumn<PorTipoSoporte>[] => [
  { accessor: 'tipo_soporte', title: 'Tipo de soporte' },
  ...cifras<PorTipoSoporte>(metas),
]

export const columnasPorProblema = (metas: Metas): DataTableColumn<PorProblema>[] => [
  { accessor: 'problema', title: 'Problema' },
  ...cifras<PorProblema>(metas),
]
