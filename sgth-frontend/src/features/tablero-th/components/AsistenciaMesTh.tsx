'use client'

import { Divider, Group, Stack, Text } from '@mantine/core'
import { SectionCard } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import type { AsistenciaMesTh as Datos } from '../services/inicioThService'

/** «3 más que», «2 menos que», «igual que» los mismos días del mes anterior. */
function comparacion(mes: number, anterior: number): string {
  const diferencia = mes - anterior
  if (diferencia === 0) return 'Igual que el mes pasado'
  return `${Math.abs(diferencia)} ${diferencia > 0 ? 'más' : 'menos'} que el mes pasado`
}

/**
 * «Asistencia del mes» (docs/diseno-inicio-talento-humano.md, 4.3; D7): los
 * permisos concedidos por tipo, frente a los mismos días del mes anterior —el
 * 16, contra el 1 al 16 del mes pasado—, y las faltas injustificadas.
 */
export function AsistenciaMesTh({ datos, accion }: { datos: Datos; accion?: React.ReactNode }) {
  return (
    <SectionCard title="Asistencia del mes"
      description="Permisos concedidos, frente a los mismos días del mes anterior." actions={accion}>
      <Stack gap="sm">
        {datos.por_tipo.map((t) => (
          <Group key={t.tipo} justify="space-between" gap="sm" wrap="nowrap">
            <Stack gap={0}>
              <Text size="sm">{t.etiqueta}</Text>
              <Text size="xs" c="dimmed">{comparacion(t.mes, t.mes_anterior)}</Text>
            </Stack>
            <Text size="lg" fw={700}>{t.mes}</Text>
          </Group>
        ))}
        <Divider />
        <Group justify="space-between" gap="sm" wrap="nowrap">
          <Text size="sm">Faltas injustificadas</Text>
          <Text size="lg" fw={700} c={datos.faltas_injustificadas ? SEMANTIC_COLOR.danger : 'dimmed'}>
            {datos.faltas_injustificadas}
          </Text>
        </Group>
      </Stack>
    </SectionCard>
  )
}
