import { Stack, Text } from '@mantine/core'
import { IconUserCheck } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import { StatusBadge, TableActions } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import { TONO_SITUACION_PASANTIA } from '../constants/pasantias'
import type { PasantiaPortal } from '../services/tiposPasantia'

interface Opciones {
  /** «Mi equipo»: con el tutor y la acción de designarlo. */
  onDesignar?: (pasantia: PasantiaPortal) => void
}

/** Las pasantías del Portal: «Mis pasantes» del tutor y los estudiantes de «Mi equipo». */
export function getColumnasPasantiasPortal({ onDesignar }: Opciones = {}): DataTableColumn<PasantiaPortal>[] {
  return [
    {
      accessor: 'estudiante',
      title: 'Estudiante',
      render: (p) => (
        <Stack gap={0}>
          <Text size="sm" fw={500}>{p.estudiante}</Text>
          <Text size="xs" c="dimmed">{p.institucion} · {p.carrera}</Text>
        </Stack>
      ),
    },
    ...(onDesignar ? [{
      accessor: 'tutor',
      title: 'Tutor',
      visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.sm})`,
      // Sin tutor, o con uno que dejó la institución: hay que designar a otro
      // (segunda revisión del #764).
      render: (p) => (
        <Text size="sm" c={p.tutor && !p.tutor_sin_vinculo ? undefined : SEMANTIC_COLOR.warning}>
          {p.tutor ? `${p.tutor}${p.tutor_sin_vinculo ? ' (sin vínculo)' : ''}` : 'Sin tutor'}
        </Text>
      ),
    } satisfies DataTableColumn<PasantiaPortal>] : []),
    {
      accessor: 'fecha_inicio',
      title: 'Período',
      width: 190,
      visibleMediaQuery: (theme) => `(min-width: ${theme.breakpoints.md})`,
      // Si terminó antes, el día que se fue, como en su ficha (segunda revisión del #764).
      render: (p) => <Text size="sm">{formatFecha(p.fecha_inicio)} – {formatFecha(p.fecha_fin_real ?? p.fecha_fin_prevista)}</Text>,
    },
    {
      accessor: 'avance',
      title: 'Asistencia',
      width: 150,
      render: (p) => (
        <Stack gap={2}>
          <Text size="sm">{p.avance.porcentaje === null ? '—' : `${p.avance.porcentaje} %`}</Text>
          {p.avance.meses_pendientes > 0 && (
            <Text size="xs" c={SEMANTIC_COLOR.warning}>
              {p.avance.meses_pendientes === 1 ? '1 mes por confirmar' : `${p.avance.meses_pendientes} meses por confirmar`}
            </Text>
          )}
        </Stack>
      ),
    },
    {
      accessor: 'situacion',
      title: 'Situación',
      width: 160,
      render: (p) => (
        <Stack gap={2}>
          <StatusBadge tone={TONO_SITUACION_PASANTIA[p.situacion]}>{p.situacion_etiqueta}</StatusBadge>
          {p.evaluacion_pendiente && <StatusBadge tone="warning">Evaluación pendiente</StatusBadge>}
        </Stack>
      ),
    },
    ...(onDesignar ? [{
      accessor: 'acciones',
      title: '',
      width: 50,
      render: (p) => (
        <TableActions actions={[{ label: 'Designar tutor', icon: <IconUserCheck size={14} />, onClick: () => onDesignar(p) }]} />
      ),
    } satisfies DataTableColumn<PasantiaPortal>] : []),
  ]
}
