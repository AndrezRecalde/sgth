import { Stack, Text } from '@mantine/core'
import { IconPackageImport } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { TableActions } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import type { PasoDeLaDesvinculacion } from '../services/desvinculacionService'

export type BienDeLaSalida = NonNullable<PasoDeLaDesvinculacion['bienes']>[number]

/**
 * Los bienes que siguen a cargo de quien sale, en el paso de los bienes. Eran
 * filas pintadas con `Group` y un botón suelto en cada una (regla 06: filas de
 * datos en `SgthTable`, su acción en `TableActions`).
 */
export const getBienesDeLaSalidaColumns = ({
  cancelada,
  onDevolver,
}: {
  /** Una desvinculación cancelada ya no recibe devoluciones. */
  cancelada: boolean
  onDevolver: (b: BienDeLaSalida) => void
}): DataTableColumn<BienDeLaSalida>[] => [
  {
    accessor: 'bien',
    title: 'Bien',
    render: (b) => (
      <Stack gap={0}>
        <Text size="sm">{b.bien}</Text>
        <Text size="xs" c="dimmed">
          {[b.codigo, b.numero_serie ? `serie ${b.numero_serie}` : null].filter(Boolean).join(' · ') || '—'}
        </Text>
      </Stack>
    ),
  },
  {
    accessor: 'fecha_asignacion',
    title: 'A su cargo desde',
    width: 140,
    render: (b) => formatFecha(b.fecha_asignacion),
  },
  {
    accessor: 'acciones',
    title: '',
    width: 50,
    render: (b) => (
      <TableActions
        actions={[{
          label: 'Registrar la devolución',
          icon: <IconPackageImport size={14} />,
          // Por el estado del registro, se deshabilita; no se esconde (regla 06).
          disabled: cancelada,
          onClick: () => onDevolver(b),
        }]}
      />
    ),
  },
]
