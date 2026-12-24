import { Alert, Button, Group, Text } from '@mantine/core'
import { IconAlertTriangle } from '@tabler/icons-react'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFechaHora } from '@/lib/fecha'
import type { CalendarioDeFeriados } from '../services/feriadoService'

interface Props {
  calendario: CalendarioDeFeriados
  /** Abre «Confirmar calendario». Solo se ofrece a quien puede gestionarlo. */
  onConfirmar: () => void
}

/** Si el año está por confirmar, quién lo confirmó, o que ya es solo de consulta. */
export function EstadoDelCalendario({ calendario, onConfirmar }: Props) {
  const { anio, cerrado, por_confirmar, puede_gestionar, confirmado_en, confirmado_por, norma } = calendario

  if (por_confirmar) {
    return (
      <Alert
        variant="light"
        color={SEMANTIC_COLOR.warning}
        icon={<IconAlertTriangle size={16} />}
        title={`El calendario de ${anio} está sin confirmar`}
      >
        <Text size="sm">
          Mientras tanto, los plazos usan los días de esta tabla, calculados con la ley.
          {puede_gestionar
            ? ' Compárelos con el cronograma oficial y confirme el calendario.'
            : ' Talento Humano los comparará con el cronograma oficial.'}
        </Text>
        {puede_gestionar && (
          <Button variant="light" size="xs" mt="sm" onClick={onConfirmar}>Confirmar calendario</Button>
        )}
      </Alert>
    )
  }

  // 2026 sigue abierto y no se pide confirmar: no hay nada que decir.
  if (!confirmado_en && !cerrado) return null

  return (
    <Group gap="xs">
      {confirmado_en && (
        <Text size="sm" c="dimmed">
          Confirmado{confirmado_por ? ` por ${confirmado_por}` : ''} el {formatFechaHora(confirmado_en, { conHora: false })}
          {norma ? `, con ${norma}` : ', sin la norma del cronograma'}.
        </Text>
      )}
      {confirmado_en && puede_gestionar && (
        <Button variant="subtle" size="compact-sm" onClick={onConfirmar}>
          {norma ? 'Cambiar la norma' : 'Agregar la norma'}
        </Button>
      )}
      {cerrado && <Text size="sm" c="dimmed">El calendario de {anio} es solo de consulta.</Text>}
    </Group>
  )
}
