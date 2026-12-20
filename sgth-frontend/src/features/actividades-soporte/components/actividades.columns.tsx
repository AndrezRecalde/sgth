import Link from 'next/link'
import { Anchor, Stack, Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { formatFecha } from '@/lib/fecha'
import type { ActividadSoporte } from '../services/actividadesSoporteService'

/** A dónde lleva la referencia: el ticket (también el que fue al proveedor), el equipo, el préstamo o la constatación. */
export function enlaceDeActividad(a: ActividadSoporte): string | null {
  if (a.id === null) return null
  switch (a.tipo) {
    case 'ticket':
    case 'actividad':
    case 'escalamiento':
    case 'gestion_proveedor': return ROUTES.TIC.TICKET(a.id)
    case 'mantenimiento':
    case 'baja': return ROUTES.TIC.EQUIPO(a.id)
    case 'entrega':
    case 'recepcion': return ROUTES.TIC.PRESTAMO(a.id)
    case 'constatacion': return ROUTES.TIC.CONSTATACION(a.id)
    case 'consumible': return ROUTES.TIC.CONSUMIBLE(a.id)
  }
}

/** Con su posición: dos entregas del mismo consumible el mismo día no tienen otra cosa que las distinga. */
export type FilaActividad = ActividadSoporte & { clave: number }

/** Las actividades por día, de la más antigua a la más reciente, como en el informe impreso. */
export const columnasActividades: DataTableColumn<FilaActividad>[] = [
  {
    accessor: 'fecha',
    title: 'Fecha',
    width: 110,
    render: (a) => <Text size="sm">{formatFecha(a.fecha)}</Text>,
  },
  {
    accessor: 'tipo',
    title: 'Actividad',
    // «Gestionado con el proveedor» (2026-12-20) es la más larga: mide 196 px.
    width: 220,
    // Es una categoría, no un estado: sin tono (regla 06).
    render: (a) => <StatusBadge>{a.tipo_etiqueta}</StatusBadge>,
  },
  {
    accessor: 'referencia',
    title: 'Referencia',
    width: 170,
    render: (a) => {
      const enlace = enlaceDeActividad(a)
      return enlace
        ? <Anchor size="sm" component={Link} href={enlace}>{a.referencia}</Anchor>
        : <Text size="sm">{a.referencia || '—'}</Text>
    },
  },
  {
    accessor: 'descripcion',
    title: 'Descripción',
    render: (a) => (
      <Stack gap={2}>
        <Text size="sm">{a.descripcion}</Text>
        {a.detalle && <Text size="xs" c="dimmed" lineClamp={2}>{a.detalle}</Text>}
      </Stack>
    ),
  },
]
