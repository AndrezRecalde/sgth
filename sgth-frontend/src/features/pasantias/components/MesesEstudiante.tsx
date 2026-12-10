import { Fragment } from 'react'
import { Divider, Group, Stack, Text } from '@mantine/core'
import { StatusBadge } from '@/components/ui'
import type { SemanticTone } from '@/config/design.tokens'
import type { EstadoMesEstudiante, MesEstudiante } from '../services/enlaceEstudianteService'
import { textoFaltas } from '../utils/asistenciaMes'

const ESTADO: Record<EstadoMesEstudiante, { tono: SemanticTone; texto: string }> = {
  confirmado:    { tono: 'success', texto: 'Confirmado' },
  incompleto:    { tono: 'warning', texto: 'Por completar' },
  por_confirmar: { tono: 'warning', texto: 'Por confirmar' },
  en_curso:      { tono: 'info', texto: 'En curso' },
  por_venir:     { tono: 'neutral', texto: 'Por venir' },
}

/** «diciembre de 2026» → «Diciembre de 2026». */
const conMayuscula = (texto: string) => texto.charAt(0).toUpperCase() + texto.slice(1)

/**
 * La asistencia de cada mes, como la ve el estudiante. Una lista y no una
 * tabla: lo abre casi siempre desde el teléfono. Las cifras, solo de lo
 * confirmado con la hoja de firmas.
 */
export function MesesEstudiante({ meses }: { meses: MesEstudiante[] }) {
  return (
    <Stack gap="xs">
      {meses.map((m, i) => (
        <Fragment key={m.mes}>
          {i > 0 && <Divider />}
          <Group justify="space-between" wrap="nowrap" gap="sm">
            <Stack gap={4} style={{ minWidth: 0 }}>
              <Text size="sm" fw={500}>{conMayuscula(m.etiqueta)}</Text>
              <StatusBadge tone={ESTADO[m.estado].tono}>{ESTADO[m.estado].texto}</StatusBadge>
            </Stack>
            {m.horas !== null ? (
              <Stack gap={0} align="flex-end">
                <Text size="sm" fw={600}>{m.horas} horas</Text>
                <Text size="xs" c="dimmed" ta="right">
                  {m.dias_asistidos} {m.dias_asistidos === 1 ? 'día' : 'días'}
                  {textoFaltas(m.faltas_justificadas ?? 0, m.faltas_injustificadas ?? 0) && ` · ${textoFaltas(m.faltas_justificadas ?? 0, m.faltas_injustificadas ?? 0)}`}
                </Text>
              </Stack>
            ) : (
              <Text size="sm" c="dimmed">—</Text>
            )}
          </Group>
        </Fragment>
      ))}
    </Stack>
  )
}
