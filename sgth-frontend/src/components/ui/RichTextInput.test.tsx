// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { RichTextInput } from './RichTextInput'

/*
| La barra salía en inglés («Bold», «Bullet list») y el cuadro del enlace pedía
| «Enter URL» y «Save»: son los textos que trae Mantine. Un botón nuevo sin su
| texto en español hace fallar la lista de abajo.
*/

const pintar = (completo: boolean) => render(
  <MantineProvider theme={theme}>
    <RichTextInput label="Contenido" value="" onChange={vi.fn()} completo={completo} />
  </MantineProvider>,
)

const botones = () => screen.getAllByRole('button').map((b) => b.getAttribute('aria-label'))

describe('RichTextInput · la barra en español', () => {
  it('la barra completa, la de los comunicados', async () => {
    pintar(true)
    await screen.findByLabelText('Negrita')

    expect(botones()).toEqual([
      'Título', 'Subtítulo', 'Cita',
      'Negrita', 'Cursiva', 'Subrayado', 'Resaltar',
      'Lista con viñetas', 'Lista numerada',
      'Enlace', 'Quitar el enlace',
      'Quitar el formato',
    ])
  })

  it('la barra corta, la de la nota clínica', async () => {
    pintar(false)
    await screen.findByLabelText('Negrita')

    expect(botones()).toEqual([
      'Negrita', 'Cursiva', 'Subrayado', 'Resaltar',
      'Lista con viñetas', 'Lista numerada',
      'Quitar el formato',
    ])
  })

  it('el cuadro del enlace', async () => {
    pintar(true)
    fireEvent.click(await screen.findByLabelText('Enlace'))

    expect(await screen.findByLabelText('Dirección del enlace')).toBeTruthy()
    expect(screen.getByText('Guardar')).toBeTruthy()
  })
})
