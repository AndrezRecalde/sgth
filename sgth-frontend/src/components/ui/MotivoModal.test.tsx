// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { MotivoModal } from './MotivoModal'

/*
| Anular una acción de personal, cancelar un encargo y revertir un lote piden
| un motivo de al menos 5 caracteres, y el campo no llevaba asterisco
| (hallazgo T11 de la tercera prueba de Acciones de Personal). Los tres, y los
| demás que confirman con motivo, pasan por este modal.
*/

const pintar = (etiqueta?: string) =>
  render(
    <MantineProvider theme={theme} env="test">
      <MotivoModal
        opened
        onClose={() => {}}
        title="Anular la acción"
        descripcion="La acción AP-2026-0041 quedará anulada."
        confirmLabel="Anular"
        etiqueta={etiqueta}
        onConfirm={() => {}}
      />
    </MantineProvider>,
  )

const rotuloDe = (campo: RegExp): string => {
  const textarea = screen.getByLabelText(campo) as HTMLTextAreaElement

  return textarea.labels?.[0]?.textContent ?? ''
}

describe('MotivoModal', () => {
  it('el motivo lleva asterisco: es obligatorio', () => {
    pintar()

    expect(rotuloDe(/^Motivo/)).toContain('*')
  })

  it('también con otro rótulo, cuando lo que se escribe no es un motivo', () => {
    pintar('Anotación')

    expect(rotuloDe(/^Anotación/)).toContain('*')
  })
})
