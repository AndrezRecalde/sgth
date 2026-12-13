import { Stack, Text } from '@mantine/core'
import { IconEdit } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import type { InstitucionEducativa } from '../services/institucionesService'

type Handlers = {
  /** Sin él, la tabla es de consulta: el auditor. */
  onEditar?: (institucion: InstitucionEducativa) => void
}

export const getColumnasInstituciones = ({ onEditar }: Handlers): DataTableColumn<InstitucionEducativa>[] => [
  {
    accessor: 'nombre',
    title: 'Institución',
    render: (i) => (
      <Stack gap={0}>
        <Text size="sm" fw={500}>{i.nombre}</Text>
        {i.siglas && <Text size="xs" c="dimmed">{i.siglas}</Text>}
      </Stack>
    ),
  },
  {
    accessor: 'tipo',
    title: 'Tipo',
    width: 170,
    // Una categoría: va sin tono (regla 06).
    render: (i) => <StatusBadge>{i.tipo_etiqueta}</StatusBadge>,
  },
  {
    accessor: 'canton',
    title: 'Ubicación',
    visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.sm})`,
    // La extranjera no tiene cantón: se ve su país.
    render: (i) => (i.extranjera ? i.pais : i.canton ? `${i.canton} (${i.provincia})` : '—'),
  },
  {
    accessor: 'convenios_count',
    title: 'Convenios',
    width: 100,
    textAlign: 'right',
  },
  {
    accessor: 'activa',
    title: 'Estado',
    width: 120,
    render: (i) => (
      <StatusBadge tone={i.activa ? 'success' : 'neutral'}>{i.activa ? 'Activa' : 'Desactivada'}</StatusBadge>
    ),
  },
  {
    accessor: 'acciones',
    title: '',
    width: 50,
    hidden: !onEditar,
    render: (i) =>
      onEditar ? (
        <TableActions actions={[{ label: 'Corregir institución', icon: <IconEdit size={14} />, onClick: () => onEditar(i) }]} />
      ) : null,
  },
]
