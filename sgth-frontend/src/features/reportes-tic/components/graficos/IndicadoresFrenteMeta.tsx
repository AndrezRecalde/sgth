import { Box, Group, Stack, Text } from '@mantine/core'
import { IconAlertTriangle, IconCircleCheck, IconMinus } from '@tabler/icons-react'
import { SectionCard } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import type { IndicadorTickets } from '../../services/reportesTicService'
import { posicionEnBarra } from '../../utils/graficos'
import { estadoIndicador, metaIndicador, valorIndicador } from '../../utils/indicadores'
import classes from './IndicadoresFrenteMeta.module.css'

const ICONO = { success: IconCircleCheck, danger: IconAlertTriangle } as const

/**
 * Gráfico 1 del reporte de la mesa de ayuda (2026-12-12): cada indicador como
 * una barra con su meta punteada. Verde si la alcanza, rojo si no; el estado
 * va también escrito, para no depender del color.
 */
export function IndicadoresFrenteMeta({ indicadores }: { indicadores: IndicadorTickets[] }) {
  return (
    <SectionCard title="Indicadores frente a su meta" description="La línea punteada es la meta de cada indicador.">
      <Stack gap="sm">
        {indicadores.map((i) => {
          const maximo = i.unidad === '%' ? 100 : 5
          const estado = estadoIndicador(i.cumple)
          const color = SEMANTIC_COLOR[estado.tono]
          const Icono = estado.tono === 'success' || estado.tono === 'danger' ? ICONO[estado.tono] : IconMinus

          return (
            <Box key={i.clave}>
              {/* En un teléfono la cifra y el estado bajan juntos, sin partirse. */}
              <Group justify="space-between" gap={4} wrap="wrap" mb={6}>
                <Text size="sm">{i.nombre}</Text>
                <Group gap="xs" wrap="nowrap" className={classes.cifra}>
                  <Text size="sm" fw={700}>{valorIndicador(i.valor, i.unidad)}</Text>
                  <Group gap={4} wrap="nowrap">
                    <Icono size={14} color={`var(--mantine-color-${color}-filled)`} aria-hidden />
                    <Text size="xs" c={color}>{estado.etiqueta} · {metaIndicador(i)}</Text>
                  </Group>
                </Group>
              </Group>
              <Box className={classes.pista} role="img"
                aria-label={`${i.nombre}: ${valorIndicador(i.valor, i.unidad)}, meta ${metaIndicador(i)}`}>
                {i.valor !== null && (
                  <Box className={classes.relleno}
                    style={{ width: `${posicionEnBarra(i.valor, maximo)}%`, background: `var(--mantine-color-${color}-6)` }} />
                )}
                {i.meta !== null && <Box className={classes.meta} style={{ left: `${posicionEnBarra(i.meta, maximo)}%` }} />}
              </Box>
            </Box>
          )
        })}
      </Stack>
    </SectionCard>
  )
}
