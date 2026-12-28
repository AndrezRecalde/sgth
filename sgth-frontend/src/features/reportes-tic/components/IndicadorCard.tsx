import { Group, Paper, Stack, Text } from '@mantine/core'
import { StatusBadge } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import type { IndicadorTickets } from '../services/reportesTicService'
import { cuentaIndicador, estadoIndicador, metaIndicador, valorIndicador } from '../utils/indicadores'

/**
 * Un indicador de la mesa de ayuda (2026-12-11): la cifra, si cumple su meta,
 * la cuenta de la que sale y la fórmula. Como un `StatCard`, pero con lo que
 * hace falta para leer un indicador sin el PDF al lado.
 */
export function IndicadorCard({ indicador: i }: { indicador: IndicadorTickets }) {
  const estado = estadoIndicador(i.cumple)

  return (
    <Paper withBorder radius="lg" p="lg" h="100%">
      <Stack gap={6}>
        {/* Parte la línea: con cinco tarjetas por fila, el nombre y el estado no caben juntos. */}
        <Group justify="space-between" align="flex-start" gap={6}>
          <Text size="xs" c="dimmed" fw={600} tt="uppercase" style={{ letterSpacing: '0.04em' }}>
            {i.nombre}
          </Text>
          <StatusBadge size="xs" tone={estado.tono}>{estado.etiqueta}</StatusBadge>
        </Group>
        <Text fz={28} fw={700} lh={1.15} c={i.cumple === false ? SEMANTIC_COLOR.danger : undefined}>
          {valorIndicador(i.valor, i.unidad)}
        </Text>
        <Text size="xs">
          {cuentaIndicador(i)} · Meta {metaIndicador(i)}
        </Text>
        <Text size="xs" c="dimmed">{i.formula}</Text>
      </Stack>
    </Paper>
  )
}
