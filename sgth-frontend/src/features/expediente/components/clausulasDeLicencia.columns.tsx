import { Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { TableActions, type TableAction } from '@/components/ui'
import type { ClausulaDeLicencia } from '../services/contratoColectivoService'

/** Las columnas de las licencias pactadas en un contrato colectivo (fase 5.3). */
export function getClausulasDeLicenciaColumns({ licenciaDe, accionesDe }: {
  /** Qué licencia es y cuánto da la ley, según el catálogo de causas. */
  licenciaDe: (c: ClausulaDeLicencia) => { titulo: string; detalle: string }
  accionesDe: (c: ClausulaDeLicencia) => TableAction[]
}): DataTableColumn<ClausulaDeLicencia>[] {
  return [
    { accessor: 'clausula', title: 'Cláusula', width: 120 },
    {
      accessor: 'causa',
      title: 'Licencia',
      render: (c) => {
        const { titulo, detalle } = licenciaDe(c)

        return (
          <div>
            <Text size="sm">{titulo}</Text>
            <Text size="xs" c="dimmed">{detalle}</Text>
          </div>
        )
      },
    },
    {
      accessor: 'dias',
      title: 'Días',
      width: 130,
      render: (c) => (
        <div>
          <Text size="sm">{c.dias} por licencia</Text>
          {c.dias_por_anio != null && <Text size="xs" c="dimmed">{c.dias_por_anio} al año</Text>}
        </div>
      ),
    },
    { accessor: 'acciones', title: '', width: 50, render: (c) => <TableActions actions={accionesDe(c)} /> },
  ]
}
