import { Group, Stack, Text } from '@mantine/core'
import { IconCalendarOff, IconDownload, IconEdit } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { TONO_SITUACION_CONVENIO } from '../constants/pasantias'
import type { Convenio } from '../services/conveniosService'

type Handlers = {
  onDescargar: (convenio: Convenio) => void
  /** Sin ellos, la tabla es de consulta: el auditor. */
  onEditar?: (convenio: Convenio) => void
  onTerminar?: (convenio: Convenio) => void
}

export const getColumnasConvenios = ({ onDescargar, onEditar, onTerminar }: Handlers): DataTableColumn<Convenio>[] => [
  {
    accessor: 'numero',
    title: 'Convenio',
    render: (c) => (
      <Stack gap={0}>
        <Text size="sm" fw={500}>{c.institucion_siglas ?? c.institucion}</Text>
        <Text size="xs" c="dimmed">N.º {c.numero}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'modalidades',
    title: 'Modalidades',
    visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.md})`,
    // Categorías: van sin tono (regla 06).
    render: (c) => (
      <Group gap={4}>
        {c.modalidades.map((m) => <StatusBadge key={m.modalidad}>{m.etiqueta}</StatusBadge>)}
      </Group>
    ),
  },
  {
    accessor: 'vigente_desde',
    title: 'Vigencia',
    width: 190,
    // En el teléfono cede su lugar a la situación, que dice lo mismo en una palabra.
    visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.sm})`,
    render: (c) => (
      <Text size="sm">
        {formatFecha(c.vigente_desde)} – {c.vigente_hasta ? formatFecha(c.vigente_hasta) : 'sin fin'}
      </Text>
    ),
  },
  {
    accessor: 'situacion',
    title: 'Situación',
    width: 130,
    render: (c) => (
      <Stack gap={2}>
        <StatusBadge tone={TONO_SITUACION_CONVENIO[c.situacion]}>{c.situacion_etiqueta}</StatusBadge>
        {/* Futura, «desde» se leía como el inicio de la vigencia. */}
        {c.terminado_en && (
          <Text size="xs" c="dimmed">
            {c.situacion === 'terminado' ? 'desde' : 'termina el'} {formatFecha(c.terminado_en)}
          </Text>
        )}
      </Stack>
    ),
  },
  {
    accessor: 'administrador',
    title: 'Administrador',
    visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.lg})`,
    render: (c) => c.administrador ?? '—',
  },
  {
    accessor: 'acciones',
    title: '',
    width: 50,
    render: (c) => (
      <TableActions
        actions={[
          {
            label: 'Descargar el PDF',
            icon: <IconDownload size={14} />,
            onClick: () => onDescargar(c),
            disabled: !c.tiene_documento,
          },
          {
            label: 'Corregir convenio',
            icon: <IconEdit size={14} />,
            onClick: () => onEditar?.(c),
            hidden: !onEditar,
            // Con la terminación puesta ya no se cambia, aunque la fecha sea
            // futura: la situación sigue «vigente» hasta ese día (revisión del #758).
            disabled: c.terminado,
          },
          {
            label: 'Darlo por terminado',
            icon: <IconCalendarOff size={14} />,
            color: 'red',
            onClick: () => onTerminar?.(c),
            hidden: !onTerminar,
            disabled: c.terminado || c.situacion === 'vencido',
          },
        ]}
      />
    ),
  },
]
