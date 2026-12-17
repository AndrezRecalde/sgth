// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { DatesProvider } from '@mantine/dates'
import { useForm } from 'react-hook-form'
import { theme } from '@/config/mantine.theme'
import type { BienFormData } from '../schemas/bien.schema'
import { valoresDeBien } from '../utils/bienFormulario'
import { BienFormCustodia } from './BienFormCustodia'

/*
| «Entregarlo ahora en custodia» al registrar un equipo (2026-12-17): muestra
| lo que pide la entrega, explica para qué sirve «Quién lo usa», y uno de
| préstamo no se entrega.
*/

vi.mock('@/features/expediente/components/BuscarServidorSelect', () => ({
  BuscarServidorSelect: ({ label, description }: { label: string; description?: string }) => (
    <div><span>{label}</span>{description && <span>{description}</span>}</div>
  ),
}))

function Formulario({ prestable = false }: { prestable?: boolean }) {
  const form = useForm<BienFormData>({ defaultValues: { ...valoresDeBien(null), prestable } })
  return <BienFormCustodia form={form} />
}

const abrir = (prestable = false) => render(
  <MantineProvider theme={theme} env="test">
    <DatesProvider settings={{ locale: 'es' }}>
      <Formulario prestable={prestable} />
    </DatesProvider>
  </MantineProvider>,
)
const interruptor = () => screen.getByLabelText('Entregarlo ahora en custodia', { exact: false }) as HTMLInputElement

afterEach(cleanup)

describe('BienFormCustodia', () => {
  it('apagado no pide nada; encendido pide la entrega y explica quién lo usa', () => {
    abrir()
    expect(screen.queryByText('Custodio')).toBeNull()

    fireEvent.click(interruptor())

    expect(screen.getByText('Custodio')).toBeTruthy()
    expect(screen.getByText('Quién lo usa, si no es el custodio')).toBeTruthy()
    expect(screen.getByText(/Déjelo vacío si lo usa el mismo custodio/)).toBeTruthy()
    expect(screen.getByLabelText('Número de memorando')).toBeTruthy()
  })

  it('un equipo de préstamo no se entrega en custodia', () => {
    abrir(true)

    expect(interruptor().disabled).toBe(true)
    expect(screen.getByText('Es un equipo de préstamo: se presta, no se entrega en custodia.')).toBeTruthy()
  })
})
