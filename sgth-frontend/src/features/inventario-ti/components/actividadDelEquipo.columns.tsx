import Link from 'next/link'
import { Anchor, Stack, Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { TONO_ESTADO_TICKET } from '@/features/helpdesk/constants/estados'
import { TONO_ESTADO_PRESTAMO } from '@/features/prestamos-ti/constants/estados'
import { formatFechaHora } from '@/lib/fecha'
import type { PrestamoDelEquipo, TicketDelEquipo } from '../services/tiposHistorial'

const dia = (v: string | null) => formatFechaHora(v, { conHora: false })

/** Resuelto o cerrado antes del tipo de soporte (2026-12-19): no se sabe qué se hizo. */
const sinClasificar = (t: TicketDelEquipo) => t.estado === 'resuelto' || t.estado === 'cerrado'

/** Los tickets del equipo en su Historial (D15). El folio abre el ticket solo a quien lo ve en la bandeja. */
export const columnasTicketsDelEquipo: DataTableColumn<TicketDelEquipo>[] = [
  { accessor: 'fecha', title: 'Fecha', width: 110, render: (t) => dia(t.fecha) },
  {
    accessor: 'codigo_ticket',
    title: 'Folio',
    width: 150,
    render: (t) => t.puede_abrir
      ? <Anchor size="sm" component={Link} href={ROUTES.TIC.TICKET(t.id)}>{t.codigo_ticket}</Anchor>
      : <Text size="sm">{t.codigo_ticket}</Text>,
  },
  {
    accessor: 'asunto',
    title: 'Asunto',
    render: (t) => (
      <Stack gap={0}>
        <Text size="sm" lineClamp={2}>{t.asunto}</Text>
        {t.actividad_relevante && <Text size="xs" c="dimmed">Actividad relevante</Text>}
      </Stack>
    ),
  },
  {
    accessor: 'estado',
    title: 'Estado',
    width: 130,
    render: (t) => <StatusBadge tone={TONO_ESTADO_TICKET[t.estado]}>{t.estado_etiqueta}</StatusBadge>,
  },
  { accessor: 'tecnico', title: 'Técnico', width: 180, render: (t) => t.tecnico ?? 'Sin asignar' },
  {
    accessor: 'tipo_soporte',
    title: 'Tipo de soporte',
    width: 200,
    render: (t) => (
      <Stack gap={0}>
        <Text size="sm" c={t.tipo_soporte_etiqueta ? undefined : 'dimmed'}>
          {t.tipo_soporte_etiqueta ?? (sinClasificar(t) ? 'Sin clasificar' : '—')}
        </Text>
        {t.dejo_mantenimiento && <Text size="xs" c="dimmed">Dejó un mantenimiento</Text>}
      </Stack>
    ),
  },
]

/** Los préstamos del equipo: los que salieron o tienen fecha para salir. */
export const columnasPrestamosDelEquipo: DataTableColumn<PrestamoDelEquipo>[] = [
  {
    accessor: 'folio',
    title: 'Folio',
    width: 150,
    render: (p) => <Anchor size="sm" component={Link} href={ROUTES.TIC.PRESTAMO(p.id)}>{p.folio}</Anchor>,
  },
  { accessor: 'servidor', title: 'Lo pidió', render: (p) => p.servidor ?? '—' },
  { accessor: 'inicio', title: 'Desde', width: 190, render: (p) => formatFechaHora(p.inicio) },
  { accessor: 'fin', title: 'Hasta', width: 190, render: (p) => formatFechaHora(p.fin) },
  {
    accessor: 'estado',
    title: 'Estado',
    width: 120,
    render: (p) => <StatusBadge tone={TONO_ESTADO_PRESTAMO[p.estado]}>{p.estado_etiqueta}</StatusBadge>,
  },
  {
    accessor: 'condicion_devolucion',
    title: 'Cómo volvió',
    render: (p) => (
      <Stack gap={0}>
        <Text size="sm">{p.condicion_devolucion ?? '—'}</Text>
        {p.novedad && <Text size="xs" c="dimmed" lineClamp={2}>{p.novedad}</Text>}
      </Stack>
    ),
  },
]
