// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { CampoMarcacion } from './CampoMarcacion'

/*
| La marcación era un interruptor pelado al final de una pila de campos, y su
| texto no decía lo que provocaba (observación O6). Ahora va en su propio
| bloque, dice la consecuencia y, en el registro, la repite como etiqueta.
*/

const pintar = (props: Partial<Parameters<typeof CampoMarcacion>[0]> = {}) => {
  const onChange = vi.fn()
  render(
    <MantineProvider theme={theme}>
      <CampoMarcacion nombramiento="nombramiento_permanente" value onChange={onChange} {...props} />
    </MantineProvider>,
  )
  return { onChange, interruptor: screen.getByRole('switch', { name: /Marcación biométrica/ }) }
}

describe('CampoMarcacion', () => {
  it('dice lo que pasa con el valor que tiene', () => {
    pintar({ value: false })

    expect(screen.getByText(/No marca: queda fuera del control de asistencia/)).toBeTruthy()
  })

  it('cambiarlo llega al formulario', () => {
    const { onChange, interruptor } = pintar({ value: true })

    fireEvent.click(interruptor)

    expect(onChange).toHaveBeenCalledWith(false)
  })

  it('lo que no marca nunca se bloquea apagado, aunque el valor llegue en true', () => {
    const { interruptor } = pintar({ nombramiento: 'servicios_profesionales', value: true })

    expect(interruptor).toHaveProperty('checked', false)
    expect(interruptor).toHaveProperty('disabled', true)
  })

  it('la etiqueta del resultado solo sale donde se pide', () => {
    pintar({ value: true })
    expect(screen.queryByText('Marca asistencia')).toBeNull()
  })

  it('en el registro repite el resultado como etiqueta', () => {
    pintar({ value: false, conEtiqueta: true })

    expect(screen.getByText('No marca asistencia')).toBeTruthy()
  })
})
