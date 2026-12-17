'use client'

import { Group, Progress, SimpleGrid, Stack, Text } from '@mantine/core'
import { SectionCard } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { REGIMEN_LABELS } from '@/lib/regimen'
import type { PlantillaTh as Datos } from '../services/inicioThService'

/** Un color por régimen, de la paleta, en la barra apilada. */
const COLOR_REGIMEN = [SEMANTIC_COLOR.success, SEMANTIC_COLOR.info, SEMANTIC_COLOR.warning, SEMANTIC_COLOR.neutral]

function Cifra({ etiqueta, valor }: { etiqueta: string; valor: number }) {
  return (
    <Stack gap={0}>
      <Text size="xl" fw={700}>{valor}</Text>
      <Text size="xs" c="dimmed">{etiqueta}</Text>
    </Stack>
  )
}

/**
 * «La plantilla» (docs/diseno-inicio-talento-humano.md, 4.3), con la misma
 * fuente que la pantalla Plantilla: las plazas por régimen, el personal por
 * tipo de nombramiento y, para quien ve el expediente, los movimientos del mes.
 */
export function PlantillaTh({ datos, accion }: { datos: Datos; accion?: React.ReactNode }) {
  const ocupadas = datos.por_regimen.reduce((s, r) => s + r.ocupadas, 0)
  const conPersonal = datos.por_modalidad.filter((m) => m.total > 0)
  const mayor = Math.max(1, ...conPersonal.map((m) => m.total))

  return (
    <SectionCard title="La plantilla" description="Plazas ocupadas por régimen y personal por tipo de nombramiento." actions={accion}>
      <Stack gap="lg">
        <Stack gap="xs">
          <Text size="sm" fw={600}>Plazas ocupadas por régimen</Text>
          {ocupadas === 0 ? (
            <Text size="sm" c="dimmed">No hay plazas ocupadas.</Text>
          ) : (
            <>
              <Progress.Root size="lg" radius="xl">
                {datos.por_regimen.map((r, i) => (
                  <Progress.Section key={r.regimen} value={(r.ocupadas / ocupadas) * 100} color={COLOR_REGIMEN[i % COLOR_REGIMEN.length]} />
                ))}
              </Progress.Root>
              <Group gap="md">
                {datos.por_regimen.map((r) => (
                  <Text key={r.regimen} size="xs">
                    {REGIMEN_LABELS[r.regimen] ?? r.regimen}: <Text span fw={600} size="xs">{r.ocupadas}</Text>
                    <Text span c="dimmed" size="xs"> de {r.plazas}</Text>
                  </Text>
                ))}
              </Group>
            </>
          )}
        </Stack>

        <Stack gap="xs">
          <Text size="sm" fw={600}>Personal por tipo de nombramiento</Text>
          {conPersonal.length === 0 ? (
            <Text size="sm" c="dimmed">Nadie con vínculo vigente.</Text>
          ) : conPersonal.map((m) => (
            <Stack key={m.tipo_nombramiento} gap={4}>
              <Group justify="space-between" gap="xs" wrap="nowrap">
                <Text size="sm" lineClamp={1}>{m.etiqueta}</Text>
                <Text size="sm" fw={600}>{m.total}</Text>
              </Group>
              <Progress value={(m.total / mayor) * 100} size="sm" radius="xl" color={SEMANTIC_COLOR.info} />
            </Stack>
          ))}
        </Stack>

        {datos.movimientos && (
          <Stack gap="xs">
            <Text size="sm" fw={600}>Movimientos del mes</Text>
            <SimpleGrid cols={3}>
              <Cifra etiqueta="Ingresos" valor={datos.movimientos.ingresos} />
              <Cifra etiqueta="Salidas" valor={datos.movimientos.salidas} />
              <Cifra etiqueta="Traslados" valor={datos.movimientos.traslados} />
            </SimpleGrid>
            <Text size="xs" c="dimmed">Solo las acciones registradas o notificadas.</Text>
          </Stack>
        )}
      </Stack>
    </SectionCard>
  )
}
