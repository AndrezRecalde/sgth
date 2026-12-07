// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { FormProvider, useForm, useWatch } from 'react-hook-form'
import { theme } from '@/config/mantine.theme'
import type { PracticaData } from '../schemas/pasantia.schema'
import type { Convenio } from '../services/conveniosService'
import type { InstitucionEducativa } from '../services/institucionesService'
import type { Modalidad, ModalidadPasantia } from '../services/modalidadesService'
import { CamposPractica } from './CamposPractica'

/*
| De dónde viene el estudiante (docs/diseno-pasantias.md, 6.4). Revisión del
| #761 (2026-12-07): al cambiar la modalidad, el convenio elegido seguía en el
| formulario aunque ya no la cubriera; no se veía y el backend lo rechazaba
| bajo un selector en blanco.
*/

const modalidad = (m: ModalidadPasantia, etiqueta: string) => ({ id: 1, modalidad: m, etiqueta, activa: true }) as Modalidad
const convenio = (id: number, modalidades: ModalidadPasantia[]) => ({
  id, institucion_educativa_id: 1, numero: `UTP-${id}`, vigente_hasta: null, situacion: 'vigente',
  modalidades: modalidades.map((m) => ({ modalidad: m, etiqueta: m })),
}) as Convenio

vi.mock('../hooks/useModalidades', () => ({
  useModalidades: () => ({
    data: [modalidad('practica_laboral', 'Práctica laboral'), modalidad('servicio_comunitario', 'Servicio comunitario')],
  }),
}))
vi.mock('../hooks/useInstituciones', () => ({
  useInstituciones: () => ({ data: [{ id: 1, nombre: 'Universidad Técnica de Prueba', siglas: 'UTP' } as InstitucionEducativa] }),
}))
vi.mock('../hooks/useConvenios', () => ({
  // El 10 cubre solo la práctica laboral; el 11, también el servicio comunitario.
  useConvenios: () => ({ data: [convenio(10, ['practica_laboral']), convenio(11, ['practica_laboral', 'servicio_comunitario'])] }),
}))

function ConvenioElegido() {
  const elegido = useWatch<PracticaData, 'convenio_id'>({ name: 'convenio_id' })

  return <p>Convenio elegido: {String(elegido)}</p>
}

function Formulario({ convenioId }: { convenioId: number }) {
  const form = useForm<PracticaData>({
    defaultValues: { modalidad: 'practica_laboral', institucion_educativa_id: 1, convenio_id: convenioId },
  })

  return (
    <FormProvider {...form}>
      <CamposPractica />
      <ConvenioElegido />
    </FormProvider>
  )
}

const pintar = (convenioId: number) =>
  render(
    <MantineProvider theme={theme} env="test">
      <Formulario convenioId={convenioId} />
    </MantineProvider>,
  )

function elegirModalidad(nombre: string) {
  // La lista del `Select` comparte la etiqueta: se toma el input.
  const input = screen.getAllByLabelText(/^Modalidad/).find((el) => el.tagName === 'INPUT')
  if (!input) throw new Error('Falta el campo «Modalidad»')

  fireEvent.click(input)
  fireEvent.click(screen.getByRole('option', { name: nombre, hidden: true }))
}

describe('CamposPractica', () => {
  it('cambiar a una modalidad que el convenio no cubre lo quita', () => {
    pintar(10)
    elegirModalidad('Servicio comunitario')

    expect(screen.getByText('Convenio elegido: null')).toBeTruthy()
  })

  it('un convenio que cubre la nueva modalidad se queda', () => {
    pintar(11)
    elegirModalidad('Servicio comunitario')

    expect(screen.getByText('Convenio elegido: 11')).toBeTruthy()
  })
})
