import { Stack, Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { plazaDelOcupante, type OcupanteDelPuesto } from '../utils/ocupantesPorModalidad'

/**
 * Quienes ocupan un puesto, en «Ver ocupantes»: la tabla de puestos solo los
 * cuenta por modalidad. Aquí la modalidad va con su etiqueta entera, que en la
 * columna del listado no cabía.
 *
 * Dos columnas sin ancho fijo, cada una con su dato secundario debajo: en el
 * teléfono el cajón ocupa la pantalla y tres columnas no cabían en 375 px.
 */
export const puestoOcupanteColumns: DataTableColumn<OcupanteDelPuesto>[] = [
  {
    accessor: 'nombre',
    title: 'Servidor',
    render: ({ nombre, cedula }) => (
      <Stack gap={0}>
        <Text size="sm">{nombre || '—'}</Text>
        {/* Espacio duro: «C.I.» no se separa del número al partir la línea. */}
        <Text size="xs" c="dimmed">{cedula ? <>C.I.&nbsp;{cedula}</> : 'Sin cédula registrada'}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'modalidad',
    title: 'Modalidad',
    render: (o) => (
      <Stack gap={0}>
        <Text size="sm">{o.modalidad || '—'}</Text>
        <Text size="xs" c="dimmed">{plazaDelOcupante(o)}</Text>
      </Stack>
    ),
  },
]
