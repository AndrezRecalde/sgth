import { Stack, Switch, Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge } from '@/components/ui'
import { dinero } from '@/lib/dinero'
import { formatFecha } from '@/lib/fecha'
import type { ActoDelReporte, ClaseDelReporte } from '../services/reporteSiithService'

/** Los actos que hay que transcribir al SIITH o al SUT, con su situación. */
export const columnasDelReporte: DataTableColumn<ActoDelReporte>[] = [
  {
    accessor: 'numero',
    title: 'Acto',
    render: (a) => (
      <Stack gap={0}>
        <Text size="sm" fw={500}>{a.numero}</Text>
        <Text size="xs" c="dimmed">Registro {formatFecha(a.fecha_registro)} · rige {formatFecha(a.fecha_efectiva)}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'servidor',
    title: 'Servidor',
    render: (a) => (
      <Stack gap={0}>
        <Text size="sm">{a.servidor}</Text>
        <Text size="xs" c="dimmed">{a.cedula ?? '—'}{a.modalidad ? ` · ${a.modalidad}` : ''}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'clase',
    title: 'Clase',
    render: (a) => (
      <Stack gap={0}>
        <Text size="sm">{a.clase}</Text>
        {a.causal && <Text size="xs" c="dimmed">{a.causal}</Text>}
      </Stack>
    ),
  },
  {
    accessor: 'destino',
    title: 'De → a',
    render: (a) => (
      <Text size="xs">
        {[a.origen.puesto, a.origen.grado, a.origen.unidad].filter(Boolean).join(' · ') || '—'}
        {a.origen.remuneracion != null ? ` (${dinero(a.origen.remuneracion)})` : ''}
        {' → '}
        {[a.destino.puesto, a.destino.grado, a.destino.unidad].filter(Boolean).join(' · ') || '—'}
        {a.destino.remuneracion != null ? ` (${dinero(a.destino.remuneracion)})` : ''}
      </Text>
    ),
  },
  {
    accessor: 'transcrito',
    title: 'Situación',
    render: (a) => a.anulacion_pendiente
      ? <StatusBadge tone="danger">Anulada: anular en el portal</StatusBadge>
      : a.transcrito
        ? <StatusBadge tone="success">Transcrito</StatusBadge>
        : <StatusBadge tone="warning">Pendiente</StatusBadge>,
  },
]

/** Qué clase se reporta a cada portal; las marcas las cambia el Director. */
export function getConfiguracionSiithColumns({ bloqueado, onCambiar }: {
  /** Sin permiso, o con un cambio en curso. */
  bloqueado: boolean
  onCambiar: (clase: ClaseDelReporte['clase'], marcas: Partial<Pick<ClaseDelReporte, 'reportable_siith' | 'reportable_sut'>>) => void
}): DataTableColumn<ClaseDelReporte>[] {
  return [
    {
      accessor: 'etiqueta',
      title: 'Clase',
      render: (c) => (
        <Stack gap={0}>
          <Text size="sm">{c.etiqueta}</Text>
          <Text size="xs" c="dimmed">{c.familia}</Text>
        </Stack>
      ),
    },
    {
      accessor: 'reportable_siith',
      title: 'SIITH',
      width: 80,
      render: (c) => (
        <Switch
          aria-label={`Reportar ${c.etiqueta} al SIITH`}
          checked={c.reportable_siith}
          disabled={bloqueado}
          onChange={(e) => onCambiar(c.clase, { reportable_siith: e.currentTarget.checked })}
        />
      ),
    },
    {
      accessor: 'reportable_sut',
      title: 'SUT',
      width: 80,
      render: (c) => (
        <Switch
          aria-label={`Reportar ${c.etiqueta} al SUT`}
          checked={c.reportable_sut}
          disabled={bloqueado}
          onChange={(e) => onCambiar(c.clase, { reportable_sut: e.currentTarget.checked })}
        />
      ),
    },
  ]
}
