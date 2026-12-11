'use client'

import { useState } from 'react'
import { Button, Group, Stack, Text } from '@mantine/core'
import { IconFileSpreadsheet } from '@tabler/icons-react'
import { PageHeader, PageShell, SectionCard } from '@/components/ui'
import { HistorialPorCedula } from '@/features/pasantias/components/HistorialPorCedula'
import { IndicadoresPasantias } from '@/features/pasantias/components/IndicadoresPasantias'
import { PeriodoReportes } from '@/features/pasantias/components/PeriodoReportes'
import { useExcelMinisterio } from '@/features/pasantias/hooks/useReportesPasantias'
import type { PeriodoPasantias } from '@/features/pasantias/services/reportesPasantiasService'

/** El año en curso, de enero a diciembre. */
function esteAnio(): PeriodoPasantias {
  const anio = new Date().getFullYear()

  return { desde: `${anio}-01-01`, hasta: `${anio}-12-31`, modalidades: [] }
}

/**
 * Los reportes de pasantías (docs/diseno-pasantias.md, 6.10 y anexo C): el
 * Excel para el Ministerio del Trabajo y los indicadores, del período
 * elegido, y el historial por cédula. Los ven Talento Humano y el auditor.
 */
export function ReportesPasantiasView() {
  const [periodo, setPeriodo] = useState<PeriodoPasantias>(esteAnio)
  const ministerio = useExcelMinisterio()

  return (
    <PageShell>
      <PageHeader
        title="Reportes de pasantías"
        description="Las pasantías que se cruzan con el período elegido, sin las anuladas."
      />

      <PeriodoReportes periodo={periodo} onCambiar={setPeriodo} />

      <SectionCard
        title="Listado para el Ministerio del Trabajo"
        description="Una fila por pasantía, con los datos de equidad del estudiante, y una hoja de resumen. No lleva correo, teléfono ni dirección."
      >
        <Stack gap="xs" align="flex-start">
          <Group>
            <Button
              variant="light"
              leftSection={<IconFileSpreadsheet size={16} />}
              loading={ministerio.isPending}
              onClick={() => ministerio.mutate(periodo)}
            >
              Descargar el Excel
            </Button>
          </Group>
          <Text size="xs" c="dimmed">
            El Ministerio no publica un formato: este es el que pidió Talento Humano. Si llega uno oficial, se cambia.
          </Text>
        </Stack>
      </SectionCard>

      <SectionCard
        title="Indicadores"
        description="Por modalidad, institución, unidad y carrera, y por género, discapacidad y autoidentificación étnica (LOSEP, art. 59)."
      >
        <IndicadoresPasantias periodo={periodo} />
      </SectionCard>

      <SectionCard
        title="Historial por cédula"
        description="Todas las pasantías de una persona, también las anuladas. No depende del período."
      >
        <HistorialPorCedula />
      </SectionCard>
    </PageShell>
  )
}
