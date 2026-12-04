import { Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions, type TableAction } from '@/components/ui'
import { dinero } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import { nombreDelObrero, type TerminacionObrero } from '../services/terminacionObreroService'

/** ¿El juez la dejó sin efecto con un reintegro ya registrado? (fase 4.5b) */
function reintegrado(t: TerminacionObrero): boolean {
  return t.reintegro?.estado === 'registrada' || t.reintegro?.estado === 'notificada'
}

/** Las columnas de «Terminaciones de obreros», con su acta de finiquito. */
export function getTerminacionesObrerosColumns(
  { accionesDe }: { accionesDe: (t: TerminacionObrero) => TableAction[] },
): DataTableColumn<TerminacionObrero>[] {
  return [
    {
      accessor: 'servidor',
      title: 'Obrero',
      render: (t) => (
        <div>
          <Text size="sm" fw={500}>{nombreDelObrero(t.servidor)}</Text>
          <Text size="xs" c="dimmed">{t.servidor?.cedula ?? '—'}</Text>
        </div>
      ),
    },
    {
      accessor: 'causal_etiqueta',
      title: 'Causal',
      render: (t) => (
        <div>
          <Text size="sm">{t.causal_etiqueta ?? '—'}</Text>
          <Text size="xs" c="dimmed">{t.codigo_registro} · desde el {formatFecha(t.fecha_efectiva)}</Text>
        </div>
      ),
    },
    {
      accessor: 'acta',
      title: 'Acta de finiquito',
      width: 220,
      render: (t) => (
        <div>
          {t.acta
            ? (
              <>
                <StatusBadge tone="success">N.º {t.acta.numero}</StatusBadge>
                <Text size="xs" c="dimmed" mt={2}>
                  {formatFecha(t.acta.fecha)} · {dinero(t.acta.valor_pagado)}
                </Text>
              </>
            )
            : reintegrado(t)
              // Quedó sin efecto y cerrada: neutral, no `info` (en curso).
              ? <StatusBadge tone="neutral">Reintegrado</StatusBadge>
              : <StatusBadge tone="warning">Pendiente</StatusBadge>}
          {t.reintegro && (
            <Text size="xs" c="dimmed" mt={2}>
              {reintegrado(t)
                ? `Sin efecto por el reintegro ${t.reintegro.codigo_registro}`
                : 'Reintegro por despido ineficaz en trámite'}
            </Text>
          )}
        </div>
      ),
    },
    {
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (t) => <TableActions actions={accionesDe(t)} />,
    },
  ]
}
