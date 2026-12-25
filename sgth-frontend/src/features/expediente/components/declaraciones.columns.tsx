import { Text } from '@mantine/core'
import { IconEdit, IconEye, IconTrash } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions, confirmar } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import type { DeclaracionJuramentada } from '@/types/api'
import { TIPO_DECLARACION_LABELS } from '../constants/declaraciones'
import { alEliminarla } from '../utils/envioDeLaDeclaracion'

type Handlers = {
  onVerDocumento: (id: number) => void
  onEdit: (item: DeclaracionJuramentada) => void
  onDelete: (id: number) => void
}

export const getDeclaracionesColumns = (
  { onVerDocumento, onEdit, onDelete }: Handlers,
): DataTableColumn<DeclaracionJuramentada>[] => [
  {
    accessor: 'tipo_declaracion',
    title: 'Tipo',
    // «Inicio de gestión» pide 149 px; con 110 la etiqueta tapaba la fecha. Más
    // ancha, en un teléfono la columna de acciones taparía el año.
    width: 150,
    render: ({ tipo_declaracion }) => (
      <StatusBadge>{TIPO_DECLARACION_LABELS[tipo_declaracion]}</StatusBadge>
    ),
  },
  {
    accessor: 'fecha_declaracion',
    title: 'Fecha',
    width: 110,
    render: ({ fecha_declaracion }) => (
      <Text size="sm">{formatFecha(fecha_declaracion)}</Text>
    ),
  },
  {
    accessor: 'codigo_barras',
    title: 'Código',
    render: ({ codigo_barras }) => (
      <Text size="sm" ff="monospace">{codigo_barras ?? '—'}</Text>
    ),
  },
  {
    accessor: 'acciones',
    title: '',
    width: 50,
    render: (item) => (
      <TableActions actions={[
        {
          // Solo aparece si la declaración tiene su PDF escaneado.
          label: 'Ver documento',
          // Se abre, no se descarga.
          icon: <IconEye size={14} />,
          hidden: !item.documento_nombre_archivo,
          onClick: () => onVerDocumento(item.id),
        },
        {
          label: 'Editar',
          icon: <IconEdit size={14} />,
          onClick: () => onEdit(item),
        },
        {
          label: 'Eliminar',
          icon: <IconTrash size={14} />,
          color: 'red',
          onClick: () => confirmar({
            title: 'Eliminar declaración',
            message: `Se eliminará esta declaración juramentada del expediente. ${alEliminarla(item.envio)}`,
            destructiva: true,
            onConfirm: () => onDelete(Number(item.id)),
          }),
        },
      ]} />
    ),
  },
]
