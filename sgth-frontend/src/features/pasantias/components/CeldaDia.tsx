'use client'

import { ActionIcon, Group, Menu, NumberInput, Text, Tooltip } from '@mantine/core'
import { IconDotsVertical } from '@tabler/icons-react'
import { StatusBadge } from '@/components/ui'
import { numeroDe } from '@/lib/numero'
import type { ValorDia } from '../hooks/useEdicionAsistencia'
import type { DiaAsistencia } from '../services/tiposPasantia'

interface Props {
  dia: DiaAsistencia
  valor: ValorDia
  editable: boolean
  error?: string
  onChange: (valor: ValorDia) => void
}

/**
 * Un día de la hoja de firmas: las horas o la falta (docs/diseno-pasantias.md,
 * 6.5). Fuera de la pasantía no hay nada. Un día que el horario no programa
 * —fin de semana o feriado— va en gris y admite horas: es jornada
 * diferenciada, y al guardar se confirma.
 */
export function CeldaDia({ dia, valor, editable, error, onChange }: Props) {
  if (!dia.en_periodo) return <Text size="sm" c="dimmed" ta="center">—</Text>

  const habilitado = editable && !dia.futuro
  const titulo = dia.feriado ? 'Feriado' : !dia.programado ? 'Fuera del horario' : dia.futuro ? 'Todavía no llega' : undefined

  const falta = valor.falta && (
    <StatusBadge tone={valor.falta === 'justificada' ? 'info' : 'danger'}>
      {valor.falta === 'justificada' ? 'Justif.' : 'Falta'}
    </StatusBadge>
  )

  return (
    <Tooltip label={error ?? titulo} disabled={!error && !titulo} withArrow>
      <Group gap={2} wrap="nowrap" justify="center">
        {falta || (
          <NumberInput
            aria-label={`Horas del ${dia.fecha}`}
            size="xs"
            w={58}
            min={0}
            max={16}
            decimalScale={2}
            decimalSeparator="."
            hideControls
            variant={dia.programado ? 'default' : 'filled'}
            disabled={!habilitado}
            error={Boolean(error)}
            value={valor.horas ?? ''}
            onChange={(v) => onChange({ horas: numeroDe(v) ?? null, falta: null })}
          />
        )}
        {habilitado && dia.programado && (
          <Menu position="bottom-end" withinPortal>
            <Menu.Target>
              <ActionIcon variant="subtle" color="slate" size="sm" aria-label={`Falta del ${dia.fecha}`}>
                <IconDotsVertical size={14} />
              </ActionIcon>
            </Menu.Target>
            <Menu.Dropdown>
              <Menu.Item onClick={() => onChange({ horas: null, falta: 'justificada' })}>Falta justificada</Menu.Item>
              <Menu.Item onClick={() => onChange({ horas: null, falta: 'injustificada' })}>Falta injustificada</Menu.Item>
              <Menu.Item disabled={!valor.falta} onClick={() => onChange({ horas: null, falta: null })}>Quitar la falta</Menu.Item>
            </Menu.Dropdown>
          </Menu>
        )}
      </Group>
    </Tooltip>
  )
}
