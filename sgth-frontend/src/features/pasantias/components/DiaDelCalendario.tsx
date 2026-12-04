'use client'

import { useState } from 'react'
import { Button, Group, NumberInput, Paper, Popover, Stack, Text, Tooltip, UnstyledButton } from '@mantine/core'
import { StatusBadge } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { numeroDe } from '@/lib/numero'
import type { DiaDelMes, Excepcion } from '../services/tiposPasantia'

interface Props {
  dia: DiaDelMes
  valor: Excepcion
  /** Lo anotado no es lo del horario. */
  esExcepcion: boolean
  horasDiarias: number
  editable: boolean
  error?: string
  /** `null`: vuelve a lo del horario. */
  onChange: (excepcion: Excepcion | null) => void
}

/**
 * Un día del calendario del mes (docs/diseno-pasantias.md, 6.5). Un día del
 * horario cuenta como asistido con la jornada; aquí se anota lo distinto: la
 * falta u otras horas. Un día fuera del horario o feriado solo admite horas:
 * es jornada diferenciada.
 */
export function DiaDelCalendario({ dia, valor, esExcepcion, horasDiarias, editable, error, onChange }: Props) {
  const [abierto, setAbierto] = useState(false)
  const [horas, setHoras] = useState<number | null>(valor.horas)
  const anotar = (excepcion: Excepcion | null) => {
    onChange(excepcion)
    setAbierto(false)
  }

  const contenido = valor.falta ? (
    <StatusBadge tone={valor.falta === 'justificada' ? 'info' : 'danger'}>{valor.falta === 'justificada' ? 'Justif.' : 'Falta'}</StatusBadge>
  ) : valor.horas ? (
    <Text size="xs" fw={esExcepcion ? 700 : 400} c={esExcepcion ? SEMANTIC_COLOR.warning : 'dimmed'}>{valor.horas} h</Text>
  ) : (
    <Text size="xs" c="dimmed">{dia.feriado ? 'Feriado' : '—'}</Text>
  )

  const celda = (
    <Paper
      withBorder
      p={4}
      radius="sm"
      mih={48}
      style={{
        backgroundColor: dia.programado ? undefined : 'var(--mantine-color-default-hover)',
        borderColor: error ? `var(--mantine-color-${SEMANTIC_COLOR.danger}-6)` : undefined,
      }}
    >
      <Stack gap={2} align="center">
        <Text size="xs" fw={600}>{Number(dia.fecha.slice(8, 10))}</Text>
        {contenido}
      </Stack>
    </Paper>
  )

  if (!editable) return <Tooltip label={error} disabled={!error}>{celda}</Tooltip>

  return (
    <Popover opened={abierto} onChange={setAbierto} position="bottom" withArrow shadow="md" withinPortal zIndex={1200}>
      <Popover.Target>
        <Tooltip label={error} disabled={!error}>
          <UnstyledButton aria-label={`Día ${dia.fecha}`} onClick={() => { setHoras(valor.horas); setAbierto((a) => !a) }}>
            {celda}
          </UnstyledButton>
        </Tooltip>
      </Popover.Target>
      <Popover.Dropdown>
        <Stack gap={6} w={240}>
          {dia.programado ? (
            <>
              <Button size="xs" variant="light" onClick={() => anotar(null)}>Asistió · {horasDiarias} h</Button>
              <Button size="xs" variant="default" onClick={() => anotar({ horas: null, falta: 'justificada' })}>Falta justificada</Button>
              <Button size="xs" variant="default" onClick={() => anotar({ horas: null, falta: 'injustificada' })}>Falta injustificada</Button>
            </>
          ) : (
            <Text size="xs" c="dimmed">{dia.feriado ? 'Feriado' : 'Fuera del horario'}: solo si vino, es jornada diferenciada.</Text>
          )}
          <Group gap={4} wrap="nowrap" align="flex-end">
            <NumberInput
              size="xs"
              label={dia.programado ? 'Otras horas' : 'Horas'}
              min={0}
              max={16}
              decimalScale={2}
              decimalSeparator="."
              hideControls
              value={horas ?? ''}
              onChange={(v) => setHoras(numeroDe(v) ?? null)}
            />
            <Button size="xs" disabled={!horas} onClick={() => anotar({ horas, falta: null })}>Anotar</Button>
          </Group>
          {!dia.programado && esExcepcion && (
            <Button size="xs" variant="subtle" color={SEMANTIC_COLOR.danger} onClick={() => anotar(null)}>Quitar las horas</Button>
          )}
        </Stack>
      </Popover.Dropdown>
    </Popover>
  )
}
