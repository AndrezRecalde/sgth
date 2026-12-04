import { Stack, Text } from '@mantine/core'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import { TONO_SITUACION_PASANTIA } from '../constants/pasantias'
import type { PasantiaFila } from '../services/tiposPasantia'

/** El listado de pasantías. Cada fila abre la ficha. */
export const COLUMNAS_PASANTIAS: DataTableColumn<PasantiaFila>[] = [
  {
    accessor: 'pasante',
    title: 'Estudiante',
    render: (p) => (
      <Stack gap={0}>
        <Text size="sm" fw={500}>{p.pasante.nombre_completo}</Text>
        <Text size="xs" c="dimmed">{p.pasante.numero_documento}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'institucion',
    title: 'Viene de',
    visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.md})`,
    render: (p) => (
      <Stack gap={0}>
        <Text size="sm">{p.institucion_siglas ?? p.institucion}</Text>
        <Text size="xs" c="dimmed">{p.modalidad_etiqueta}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'unidad',
    title: 'Unidad y tutor',
    visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.lg})`,
    render: (p) => (
      <Stack gap={0}>
        <Text size="sm">{p.unidad}</Text>
        <Text size="xs" c={p.tutor ? 'dimmed' : SEMANTIC_COLOR.warning}>{p.tutor ?? 'Sin tutor'}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'fecha_inicio',
    title: 'Período',
    width: 190,
    visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.sm})`,
    render: (p) => <Text size="sm">{formatFecha(p.fecha_inicio)} – {formatFecha(p.fecha_fin_prevista)}</Text>,
  },
  {
    accessor: 'situacion',
    title: 'Situación',
    width: 140,
    render: (p) => <StatusBadge tone={TONO_SITUACION_PASANTIA[p.situacion]}>{p.situacion_etiqueta}</StatusBadge>,
  },
]
