import { Stack, Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { plazaDelOcupante, type OcupanteDelPuesto } from '../utils/ocupantesPorModalidad'

/**
 * Quienes ocupan un puesto, en «Ver ocupantes»: la tabla de puestos solo los
 * cuenta por modalidad. Aquí la modalidad va con su etiqueta entera, que en la
 * columna del listado no cabía.
 */
export const puestoOcupanteColumns: DataTableColumn<OcupanteDelPuesto>[] = [
  {
    accessor: 'nombre',
    title: 'Servidor',
    render: ({ nombre, cedula }) => (
      <Stack gap={0}>
        <Text size="sm">{nombre || '—'}</Text>
        <Text size="xs" c="dimmed">{cedula ? `C.I. ${cedula}` : 'Sin cédula registrada'}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'modalidad',
    title: 'Modalidad',
    width: 170,
    render: ({ modalidad }) => <Text size="sm">{modalidad || '—'}</Text>,
  },
  {
    accessor: 'ocupa_plaza',
    title: 'Plaza',
    width: 130,
    render: (o) => <Text size="sm">{plazaDelOcupante(o)}</Text>,
  },
]
