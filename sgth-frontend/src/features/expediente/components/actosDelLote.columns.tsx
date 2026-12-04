import { Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge } from '@/components/ui'
import { dinero } from '@/lib/dinero'
import type { ActoDelLote, LoteAccion } from '../services/contratoColectivoService'
import { ESTADO_LABELS, TONO_ACCION } from '../utils/estadoAccionPersonal'

/** Las columnas de los actos de un lote: quién, cuánto (si cambia) y en qué estado. */
export function getActosDelLoteColumns(tipo?: LoteAccion['tipo']): DataTableColumn<ActoDelLote>[] {
  const traspaso = tipo === 'traspaso_puesto'

  return [
    {
      accessor: 'nombre',
      title: tipo === 'incremento_obreros' ? 'Obrero' : 'Ocupante',
      render: (a) => (
        <div>
          <Text size="sm">{a.nombre}</Text>
          <Text size="xs" c="dimmed">{a.cedula ?? '—'}</Text>
        </div>
      ),
    },
    // En el traspaso la remuneración no cambia: el puesto se va con ella.
    ...(traspaso ? [] : [
      { accessor: 'remuneracion_actual', title: 'Actual', width: 110, render: (a: ActoDelLote) => dinero(a.remuneracion_actual) },
      { accessor: 'remuneracion_nueva', title: 'Nueva', width: 110, render: (a: ActoDelLote) => dinero(a.remuneracion_nueva) },
    ]),
    {
      accessor: 'estado',
      title: 'Estado',
      width: 170,
      render: (a) => (
        <div>
          <StatusBadge tone={TONO_ACCION[a.estado]}>{ESTADO_LABELS[a.estado]}</StatusBadge>
          {a.codigo_registro && <Text size="xs" c="dimmed">{a.codigo_registro}</Text>}
        </div>
      ),
    },
  ]
}
