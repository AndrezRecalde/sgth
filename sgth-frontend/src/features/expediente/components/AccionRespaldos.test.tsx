// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { MovimientoPersonal } from '@/types/api'
import { AccionRespaldos } from './AccionRespaldos'

/*
| El bloque «Firmantes sellados» montaba las dos filas siempre que alguna de
| las dos tuviera nombre.
|
| Una acción de personal la firman la autoridad nominadora y Talento Humano,
| pero la constancia de una autoridad electa y la hoja de registro interno del
| obrero las firma solo Talento Humano: en esas salía «Autoridad —», vacía,
| como si les faltara un firmante. El documento impreso nunca tuvo el problema
| —imprime una sola línea— y la pantalla sí (hallazgo N19).
*/

const pintar = (m: Partial<MovimientoPersonal>) =>
  render(
    <MantineProvider theme={theme}>
      <AccionRespaldos m={m as MovimientoPersonal} />
    </MantineProvider>,
  )

describe('AccionRespaldos · firmantes sellados', () => {
  it('una acción de personal enseña las dos firmas', () => {
    pintar({
      firmante_autoridad_nombre: 'Marcela Quiñónez',
      firmante_autoridad_cargo: 'Prefecta Provincial',
      firmante_th_nombre: 'Luis Mina',
      firmante_th_cargo: 'Director de Talento Humano',
    })

    expect(screen.getByText('Marcela Quiñónez')).toBeTruthy()
    expect(screen.getByText('Luis Mina')).toBeTruthy()
    expect(screen.getByText('Prefecta Provincial')).toBeTruthy()
  })

  it('un acto que solo firma Talento Humano no enseña una fila de autoridad vacía', () => {
    // La constancia de la autoridad electa y la hoja del obrero.
    pintar({
      firmante_autoridad_nombre: null,
      firmante_th_nombre: 'Luis Mina',
      firmante_th_cargo: 'Director de Talento Humano',
    })

    expect(screen.getByText('Luis Mina')).toBeTruthy()
    expect(screen.queryByText('Autoridad')).toBeNull()
  })

  it('sin ningún firmante sellado no monta el bloque', () => {
    pintar({ firmante_autoridad_nombre: null, firmante_th_nombre: null })

    expect(screen.queryByText('Firmantes sellados')).toBeNull()
  })
})

/*
| El dictamen salía como se guarda: «no_apto». Se notó al arreglar la jubilación
| con ficha «no apto», que desde el 2026-12-02 se registra y lo enseña.
*/
describe('AccionRespaldos · dictamen médico', () => {
  it('el dictamen se lee con su nombre', () => {
    pintar({
      requiere_dictamen_medico: true,
      solicitud_certificacion: { id: 1, estado: 'completada', dictamen: 'no_apto' },
    })

    expect(screen.getByText('No apto')).toBeTruthy()
    expect(screen.queryByText('no_apto')).toBeNull()
  })

  it('sin dictamen todavía, pendiente', () => {
    pintar({
      requiere_dictamen_medico: true,
      solicitud_certificacion: { id: 1, estado: 'pendiente', dictamen: null },
    })

    expect(screen.getByText('Pendiente')).toBeTruthy()
  })

  it('si no pide ficha, no la requiere', () => {
    pintar({ requiere_dictamen_medico: false })

    expect(screen.getByText('No requiere')).toBeTruthy()
  })
})
