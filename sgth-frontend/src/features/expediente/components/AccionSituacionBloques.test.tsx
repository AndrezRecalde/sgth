// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { MovimientoPersonal } from '@/types/api'
import { AccionSituacionBloques } from './AccionSituacionBloques'

/*
| El cajón del detalle solo enseñaba «Plazo» si el acto era una adenda; para
| cualquier otro ponía «Lugar de trabajo» en su lugar. Un ingreso de servicios
| ocasionales propone un plazo y no se decía en ninguna parte, ni para
| desmentirlo (hallazgo H11).
*/

const pintar = (m: Partial<MovimientoPersonal>) =>
  render(
    <MantineProvider theme={theme}>
      <AccionSituacionBloques m={m as MovimientoPersonal} botonEditar={null} />
    </MantineProvider>,
  )

describe('AccionSituacionBloques · el plazo del vínculo', () => {
  it('el ingreso de un ocasional dice hasta cuándo va', () => {
    pintar({
      clase: 'ingreso',
      propone_situacion: true,
      fecha_fin_propuesta: '2027-12-31',
    })

    expect(screen.getByText('Plazo')).toBeTruthy()
    expect(screen.getByText('Hasta el 31/12/2027')).toBeTruthy()
  })

  it('el ingreso sin plazo lo dice también: indefinido', () => {
    // Un nombramiento permanente. «Indefinido» es un dato del vínculo, no un
    // hueco, así que la fila sale igual.
    pintar({
      clase: 'ingreso',
      propone_situacion: true,
      fecha_fin_propuesta: null,
    })

    expect(screen.getByText('Plazo')).toBeTruthy()
    expect(screen.getByText('Indefinido')).toBeTruthy()
  })

  it('un acto que no propone plazo no añade la fila', () => {
    pintar({
      clase: 'traslado',
      propone_situacion: true,
      fecha_fin_propuesta: null,
      lugar_trabajo: 'Quinindé',
    })

    expect(screen.queryByText('Plazo')).toBeNull()
    expect(screen.getByText('Quinindé')).toBeTruthy()
  })

  it('la subrogación no: su período va en su propio bloque', () => {
    pintar({
      clase: 'subrogacion',
      propone_situacion: true,
      fecha_fin_propuesta: '2027-03-31',
    })

    expect(screen.getByText('Puesto subrogado')).toBeTruthy()
    expect(screen.queryByText('Plazo')).toBeNull()
  })
})
