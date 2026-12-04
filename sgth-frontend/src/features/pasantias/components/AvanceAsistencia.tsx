import { SimpleGrid } from '@mantine/core'
import { IconCalendarStats, IconClock, IconPercentage } from '@tabler/icons-react'
import { StatCard } from '@/components/ui'
import type { ResumenAsistencia } from '../services/tiposPasantia'
import { textoFaltas } from '../utils/asistenciaMes'

/**
 * El avance (docs/diseno-pasantias.md, 6.5): las horas frente a las que pide
 * la institución, el porcentaje de asistencia frente al 80 % y los meses que
 * terminaron sin confirmar. El porcentaje se cuenta sobre los meses confirmados.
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
        hint={`Mínimo ${r.minimo} % · ${r.dias_asistidos} de ${r.dias_programados} días${faltas ? ` · ${textoFaltas(r.faltas_justificadas, r.faltas_injustificadas)}` : ''}`}
      />
      <StatCard
        label="Meses confirmados"
        value={`${r.meses_confirmados} de ${r.meses_total}`}
        icon={IconCalendarStats}
        tone={r.meses_pendientes ? 'warning' : undefined}
        hint={r.meses_pendientes ? `${r.meses_pendientes === 1 ? '1 terminó' : `${r.meses_pendientes} terminaron`} sin confirmar` : 'Ninguno atrasado'}
      />
    </SimpleGrid>
  )
}
