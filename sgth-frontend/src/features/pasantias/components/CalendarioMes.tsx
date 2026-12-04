'use client'

import { SimpleGrid, Text } from '@mantine/core'
import { DIAS_SEMANA } from '../constants/pasantias'
import type { DiaDelMes, Excepcion } from '../services/tiposPasantia'
import { valorDelDia } from '../utils/asistenciaMes'
import { DiaDelCalendario } from './DiaDelCalendario'

interface Props {
  dias: DiaDelMes[]
  excepciones: Record<string, Excepcion>
  horasDiarias: number
  editable: boolean
  errores: Record<string, string>
  onCambiar: (fecha: string, excepcion: Excepcion | null) => void
}

/**
 * El mes como en la hoja de firmas: una fila por semana, de lunes a domingo.
 * Solo los días dentro de la pasantía; los demás quedan en blanco.
 */
export function CalendarioMes({ dias, excepciones, horasDiarias, editable, errores, onCambiar }: Props) {
  const blancos = dias.length ? dias[0].dia - 1 : 0

  return (
    <SimpleGrid cols={7} spacing={4} verticalSpacing={4}>
      {DIAS_SEMANA.map((d) => (
        <Text key={d.value} size="xs" c="dimmed" ta="center" fw={600}>{d.corto}</Text>
      ))}
      {Array.from({ length: blancos }, (_, i) => <div key={`blanco-${i}`} />)}
      {dias.map((dia) => (
        <DiaDelCalendario
          key={dia.fecha}
          dia={dia}
          valor={valorDelDia(dia, excepciones, horasDiarias)}
          esExcepcion={dia.fecha in excepciones}
          horasDiarias={horasDiarias}
          editable={editable}
          error={errores[dia.fecha]}
          onChange={(excepcion) => onCambiar(dia.fecha, excepcion)}
        />
      ))}
    </SimpleGrid>
  )
}
