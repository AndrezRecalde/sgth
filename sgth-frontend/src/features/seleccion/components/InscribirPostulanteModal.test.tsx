// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { InscribirPostulanteModal } from './InscribirPostulanteModal'

/*
| Al confirmar la incorporación de un candidato, su ficha de servidor nace con
| la cédula que se tecleó aquí, y tras enviarlo al Dispensario ya no se cambia.
| El aviso sale por eso en la inscripción, y no impide inscribir.
*/

const inscribir = vi.hoisted(() => vi.fn(() => Promise.resolve()))
vi.mock('../hooks/useConvocatoria', () => ({
  useInscribirPostulante: () => ({ mutateAsync: inscribir, isPending: false }),
}))

const AVISO = /Revise la cédula/

const escribir = (etiqueta: RegExp, valor: string) =>
  fireEvent.change(screen.getByLabelText(etiqueta), { target: { value: valor } })

describe('InscribirPostulanteModal · aviso de cédula mal escrita', () => {
  it('avisa y deja inscribir', async () => {
    render(
      <MantineProvider theme={theme} env="test">
        <InscribirPostulanteModal opened onClose={() => {}} convocatoriaId={1} />
      </MantineProvider>,
    )
    expect(screen.queryByText(AVISO)).toBeNull()

    escribir(/^Cédula de ciudadanía/, '0102030401')
    expect(await screen.findByText(AVISO)).toBeTruthy()

    escribir(/^Correo electrónico/, 'persona@prueba.test')
    escribir(/^Primer nombre/, 'Persona')
    escribir(/^Primer apellido/, 'De Prueba')
    fireEvent.click(screen.getByRole('combobox', { name: /^Género/ }))
    fireEvent.click(await screen.findByText('Otro'))
    fireEvent.click(screen.getByRole('button', { name: 'Inscribir candidato' }))

    await waitFor(() => expect(inscribir).toHaveBeenCalledWith(expect.objectContaining({ cedula: '0102030401' })))
  })
})
