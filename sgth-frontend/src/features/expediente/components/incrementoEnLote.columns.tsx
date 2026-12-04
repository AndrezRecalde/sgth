import { Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { dinero } from '@/lib/dinero'
import type { FilaDelIncremento } from '../services/contratoColectivoService'

/** La vista previa del incremento en lote: cada obrero, su remuneración y la nueva. */
export const columnasDelIncremento: DataTableColumn<FilaDelIncremento>[] = [
  {
    accessor: 'nombre',
    title: 'Obrero',
    render: (f) => (
      <div>
        <Text size="sm">{f.nombre}</Text>
        <Text size="xs" c="dimmed">{[f.puesto, f.unidad].filter(Boolean).join(' · ') || '—'}</Text>
      </div>
    ),
  },
  { accessor: 'remuneracion_actual', title: 'Actual', width: 110, render: (f) => dinero(f.remuneracion_actual) },
  { accessor: 'remuneracion_nueva', title: 'Nueva', width: 110, render: (f) => dinero(f.remuneracion_nueva) },
]
