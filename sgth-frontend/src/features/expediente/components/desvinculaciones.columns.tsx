import { Progress, Stack, Text } from '@mantine/core'
import { IconList } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { ETIQUETA_DESVINCULACION, TONO_DESVINCULACION } from '../utils/estadoDesvinculacion'
import type { Desvinculacion } from '../services/desvinculacionService'

/** El listado de las desvinculaciones (fase 7.4a). */
export const getDesvinculacionesColumns = ({
  onVer,
}: {
  onVer: (d: Desvinculacion) => void
}): DataTableColumn<Desvinculacion>[] => [
  {
    accessor: 'servidor',
    title: 'Servidor',
    render: (d) => (
      <Stack gap={0}>
        <Text size="sm" fw={500}>{d.servidor}</Text>
        <Text size="xs" c="dimmed">{d.cedula ?? '—'}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'fecha_salida',
    title: 'Salida',
    render: (d) => (
      <Stack gap={0}>
        <Text size="sm">{formatFecha(d.fecha_salida)}</Text>
        <Text size="xs" c="dimmed">{d.causal ?? 'Cese'}{d.acto ? ` · ${d.acto}` : ''}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'pasos_hechos',
    title: 'Pasos',
    width: 160,
    render: (d) => (
      <Stack gap={2}>
        <Text size="xs">{d.pasos_hechos} de {d.pasos_total}</Text>
        <Progress value={(d.pasos_hechos / Math.max(d.pasos_total, 1)) * 100} size="sm" />
      </Stack>
    ),
  },
  {
    accessor: 'estado',
    title: 'Estado',
    render: (d) => <StatusBadge tone={TONO_DESVINCULACION[d.estado]}>{ETIQUETA_DESVINCULACION[d.estado]}</StatusBadge>,
  },
  {
    // La última, con el ancho fijo de las demás tablas (regla 06).
    accessor: 'acciones',
    title: '',
    width: 50,
    render: (d) => (
      <TableActions actions={[{ label: 'Ver sus pasos', icon: <IconList size={14} />, onClick: () => onVer(d) }]} />
    ),
  },
]
