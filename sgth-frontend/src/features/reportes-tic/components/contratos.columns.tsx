import Link from 'next/link'
import { Anchor, Stack, Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge } from '@/components/ui'
import type { SemanticTone } from '@/config/design.tokens'
import { ROUTES } from '@/config/routes'
import { TONO_VEREDICTO } from '@/features/helpdesk/constants/proveedor'
import { formatFecha, formatFechaHora } from '@/lib/fecha'
import type { ContratoDelReporte, RequerimientoDelReporte, SituacionRequerimiento } from '../services/tiposReporteContratos'
import classes from './contratos.module.css'

const TONO_SITUACION: Record<SituacionRequerimiento, SemanticTone> = {
  ...TONO_VEREDICTO, por_recibir: 'info', con_proveedor: 'info', devuelto: 'neutral', anulado: 'neutral',
}

/** Con punto decimal, como el resto del sistema; sin dato, un guion. */
export const numeroDeDias = (v: number | null) => (v === null ? '—' : Number.isInteger(v) ? String(v) : v.toFixed(1))

/** «1 hábil», «2.8 hábiles». */
export const diasHabiles = (v: number | null) => `${numeroDeDias(v)} ${v === 1 ? 'hábil' : 'hábiles'}`

/** «3.7 / 6»: el promedio y el que más tardó. */
const promedioYMaximo = (promedio: number | null, maximo: number | null) =>
  promedio === null ? '—' : `${numeroDeDias(promedio)} / ${numeroDeDias(maximo)}`

const instante = (v: string | null) => formatFechaHora(v, { conHora: false })

/** «01/12» si es del año en que se escaló; si no, la fecha completa. */
const delMismoAnio = (v: string, escalado: string) => {
  const completa = instante(v)
  return completa.slice(6) === instante(escalado).slice(6) ? completa.slice(0, 5) : completa
}

/** En la tabla basta «No cubierto», como en el veredicto: el reporte ya es del contrato. */
const ETIQUETA_CORTA: Partial<Record<SituacionRequerimiento, string>> = { no_cubierto: 'No cubierto' }

/** Una cifra arriba y su detalle, en gris, debajo. */
const conDetalle = (principal: React.ReactNode, ...detalles: (string | null | false)[]) => (
  <Stack gap={0}>
    <Text size="sm">{principal}</Text>
    {detalles.filter(Boolean).map((d) => <Text key={String(d)} size="xs" c="dimmed">{d}</Text>)}
  </Stack>
)

/*
| Las dos tablas caben a 1366 px sin apretar ninguna columna (la revisión en el
| navegador las encontró partiendo el RP y el folio en tres renglones): lo
| secundario va debajo de lo principal, en la misma celda.
|
| Todas las columnas llevan ancho, y suman menos de los 993 px que tiene la
| tabla a 1366. Una sin ancho se encoge a su mínimo cuando la tabla no cabe: en
| un teléfono, el contrato y el equipo quedaban en 105 px, con una palabra por
| renglón (revisión con main, 2026-12-21). Con ancho, la tabla se desplaza.
*/

/** El ancho de la tabla en una pantalla de 1366 px; las columnas no lo pasan. */
export const ANCHO_DE_LA_TABLA = 993

export const columnasContratos: DataTableColumn<ContratoDelReporte>[] = [
  {
    accessor: 'proceso',
    title: 'Contrato',
    width: 240,
    render: (c) => conDetalle(
      <Text span size="sm" fw={500}>{c.proceso}</Text>,
      [c.tipo, c.proveedor].filter(Boolean).join(' · ') || null,
      c.administrador && `Administra ${c.administrador}`,
    ),
  },
  { accessor: 'requerimientos', title: 'Requerimientos', width: 125 },
  { accessor: 'resueltos', title: 'Resueltos', width: 95 },
  { accessor: 'no_cubiertos', title: 'No cubiertos', width: 100 },
  { accessor: 'sin_arreglo', title: 'Sin arreglo', width: 95 },
  { accessor: 'devueltos', title: 'Devueltos', width: 95 },
  { accessor: 'en_curso', title: 'En curso', width: 90 },
  {
    accessor: 'dias_promedio',
    title: 'Días prom. / máx.',
    width: 135,
    render: (c) => conDetalle(promedioYMaximo(c.dias_promedio, c.dias_maximo),
      c.dias_habiles_promedio !== null && `${promedioYMaximo(c.dias_habiles_promedio, c.dias_habiles_maximo)} hábiles`),
  },
]

export const columnasRequerimientos = (conContrato: boolean): DataTableColumn<RequerimientoDelReporte>[] => [
  {
    accessor: 'numero',
    title: 'Requerimiento',
    width: 140,
    render: (f) => conDetalle(<Text span size="sm" className={classes.codigo}>{f.numero}</Text>, conContrato && f.contrato),
  },
  {
    accessor: 'folio',
    title: 'Ticket',
    width: 155,
    render: (f) => (
      <Stack gap={0}>
        <Anchor size="sm" component={Link} href={ROUTES.TIC.TICKET(f.ticket_id)} className={classes.codigo}>{f.folio ?? '—'}</Anchor>
        <Text size="xs" c="dimmed" lineClamp={1}>{f.asunto}</Text>
      </Stack>
    ),
  },
  { accessor: 'equipo', title: 'Equipo', width: 165, render: (f) => f.equipo ?? '—' },
  {
    accessor: 'escalado_en',
    title: 'Escalado',
    width: 145,
    // Sin partir: si no, la tabla las encoge hasta dejar «recibido» solo en su renglón.
    render: (f) => (
      <Stack gap={0} className={classes.codigo}>
        <Text size="sm">{instante(f.escalado_en)}</Text>
        {f.recibido_en && <Text size="xs" c="dimmed">recibido {delMismoAnio(f.recibido_en, f.escalado_en)}</Text>}
        {f.requerimiento_en && <Text size="xs" c="dimmed">requerimiento {delMismoAnio(f.requerimiento_en, f.escalado_en)}</Text>}
      </Stack>
    ),
  },
  { accessor: 'atendido_en', title: 'Atendido', width: 100, render: (f) => formatFecha(f.atendido_en) },
  {
    accessor: 'situacion',
    title: 'Situación',
    width: 165,
    render: (f) => <StatusBadge tone={TONO_SITUACION[f.situacion]}>{ETIQUETA_CORTA[f.situacion] ?? f.situacion_etiqueta}</StatusBadge>,
  },
  {
    accessor: 'dias',
    title: 'Días',
    width: 120,
    render: (f) => f.dias === null ? '—' : conDetalle(
      `${f.dias} · ${diasHabiles(f.dias_habiles)}`,
      f.en_curso && 'en curso, hasta hoy',
      f.dias_desde === 'recepcion' && 'desde la recepción',
    ),
  },
]
