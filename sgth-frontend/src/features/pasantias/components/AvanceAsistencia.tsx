import { SimpleGrid } from '@mantine/core'
import { IconCalendarStats, IconClock, IconPercentage } from '@tabler/icons-react'
import { StatCard } from '@/components/ui'
import type { ResumenAsistencia } from '../services/tiposPasantia'

/**
 * El avance (docs/diseno-pasantias.md, 6.5): las horas frente a las que pide
 * la institución, el porcentaje de asistencia frente al 80 % y las semanas
 * que faltan por pasar. El porcentaje se cuenta sobre las semanas registradas.
 */
export function AvanceAsistencia({ resumen: r }: { resumen: ResumenAsistencia }) {
  const tonoPorcentaje = r.porcentaje === null ? 'neutral' : r.alcanza_minimo ? 'success' : 'danger'
  const faltas = r.faltas_injustificadas + r.faltas_justificadas

  return (
    <SimpleGrid cols={{ base: 1, sm: 3 }} spacing="md">
      <StatCard
        label="Horas cumplidas"
        value={r.horas_requeridas ? `${r.horas} de ${r.horas_requeridas}` : r.horas}
        icon={IconClock}
        hint={r.horas_requeridas ? 'Las que pide la institución educativa' : undefined}
      />
      <StatCard
        label="Asistencia"
        value={r.porcentaje === null ? '—' : `${r.porcentaje} %`}
        icon={IconPercentage}
        tone={tonoPorcentaje}
        hint={`Mínimo ${r.minimo} % · ${r.dias_asistidos} de ${r.dias_programados} días${faltas ? ` · ${faltas} faltas (${r.faltas_justificadas} justificadas)` : ''}`}
      />
      <StatCard
        label="Semanas registradas"
        value={`${r.semanas_registradas} de ${r.semanas_total}`}
        icon={IconCalendarStats}
        tone={r.semanas_pendientes ? 'warning' : undefined}
        hint={r.semanas_pendientes ? `${r.semanas_pendientes} ya pasaron sin registrar` : 'Ninguna atrasada'}
      />
    </SimpleGrid>
  )
}
