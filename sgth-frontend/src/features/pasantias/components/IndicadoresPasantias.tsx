'use client'

import { Group, Paper, Progress, SimpleGrid, Stack, Text } from '@mantine/core'
import { IconChartBar, IconSchool, IconUsers } from '@tabler/icons-react'
import { DataState, StatCard } from '@/components/ui'
import { useIndicadoresPasantias } from '../hooks/useReportesPasantias'
import type { GrupoIndicador, PeriodoPasantias } from '../services/reportesPasantiasService'

/**
 * Los indicadores del período (docs/diseno-pasantias.md, 6.10): por
 * modalidad, institución, unidad y carrera, y por género, discapacidad y
 * autoidentificación étnica, que es lo que pide la LOSEP (art. 59). Cada
 * estudiante cuenta una vez por grupo.
 */
export function IndicadoresPasantias({ periodo }: { periodo: PeriodoPasantias }) {
  const { data, isLoading, error, refetch } = useIndicadoresPasantias(periodo)

  return (
    <DataState
      loading={isLoading}
      error={error}
      onRetry={refetch}
      empty={!data?.pasantias}
      emptyProps={{
        icon: IconChartBar,
        title: 'Ninguna pasantía en el período',
        description: 'Amplíe el período o quite las modalidades elegidas.',
      }}
    >
      {data && (
        <Stack gap="md">
          <SimpleGrid cols={{ base: 1, sm: 2 }} spacing="md">
            <StatCard label="Estudiantes" value={data.estudiantes} icon={IconUsers} hint="Cada uno cuenta una vez" />
            <StatCard label="Pasantías" value={data.pasantias} icon={IconSchool} hint="Sin las anuladas" />
          </SimpleGrid>
          <SimpleGrid cols={{ base: 1, md: 2, lg: 3 }} spacing="md">
            {data.grupos.map((g) => <Grupo key={g.clave} grupo={g} estudiantes={data.estudiantes} />)}
          </SimpleGrid>
        </Stack>
      )}
    </DataState>
  )
}

function Grupo({ grupo, estudiantes }: { grupo: GrupoIndicador; estudiantes: number }) {
  return (
    <Paper withBorder radius="md" p="md">
      <Text fw={600} size="sm" mb="sm">{grupo.titulo}</Text>
      <Stack gap="xs">
        {grupo.filas.map((f) => (
          <div key={f.etiqueta}>
            <Group justify="space-between" gap="xs" wrap="nowrap">
              <Text size="sm" truncate title={f.etiqueta}>{f.etiqueta}</Text>
              <Text size="sm" fw={600}>{f.total}</Text>
            </Group>
            <Progress value={estudiantes ? (f.total / estudiantes) * 100 : 0} size="xs" aria-hidden />
          </div>
        ))}
      </Stack>
    </Paper>
  )
}
