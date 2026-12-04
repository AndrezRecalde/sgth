import { Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions, type TableAction } from '@/components/ui'
import { dinero } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import type { ContratoColectivo, SalarioBasico } from '../services/contratoColectivoService'

/** «Desde el …, hasta el …» o «sin fecha de fin». */
export const vigencia = (c: ContratoColectivo) =>
  `Desde el ${formatFecha(c.vigencia_desde)}${c.vigencia_hasta ? ` hasta el ${formatFecha(c.vigencia_hasta)}` : ', sin fecha de fin'}`

/** Las columnas de los contratos colectivos registrados. */
export function getContratosColectivosColumns(
  { accionesDe }: { accionesDe: (c: ContratoColectivo) => TableAction[] },
): DataTableColumn<ContratoColectivo>[] {
  return [
    {
      accessor: 'numero',
      title: 'Contrato',
      render: (c) => (
        <div>
          <Text size="sm" fw={500}>N.º {c.numero}</Text>
          <Text size="xs" c="dimmed">{vigencia(c)}</Text>
        </div>
      ),
    },
    {
      accessor: 'dictamen_finanzas_numero',
      title: 'Dictamen de Finanzas',
      width: 230,
      render: (c) => (c.tiene_dictamen
        ? (
          <div>
            <StatusBadge tone="success">N.º {c.dictamen_finanzas_numero}</StatusBadge>
            <Text size="xs" c="dimmed" mt={2}>{formatFecha(c.dictamen_finanzas_fecha)}</Text>
          </div>
        )
        : <StatusBadge tone="warning">Sin dictamen: no se aplica</StatusBadge>),
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (c) => <TableActions actions={accionesDe(c)} />,
    },
  ]
}

/** Las columnas del salario básico unificado de cada año. */
export function getSalariosBasicosColumns(
  { accionesDe }: { accionesDe: (s: SalarioBasico) => TableAction[] },
): DataTableColumn<SalarioBasico>[] {
  return [
    { accessor: 'anio', title: 'Año', width: 90 },
    { accessor: 'monto', title: 'Salario básico', width: 150, render: (s) => dinero(s.monto) },
    { accessor: 'acuerdo', title: 'Acuerdo ministerial', render: (s) => s.acuerdo ?? '—' },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (s) => <TableActions actions={accionesDe(s)} />,
    },
  ]
}
