// @vitest-environment jsdom
import { useEffect } from 'react'
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { FormProvider, useForm } from 'react-hook-form'
import { theme } from '@/config/mantine.theme'
import type { EstudianteData } from '../schemas/pasantia.schema'
import { ESTUDIANTE_VACIO } from '../utils/formulario'
import { CamposEquidad } from './CamposEquidad'

/*
| El representante del estudiante (docs/diseno-pasantias.md, 3.3). Revisión del
| #761 (2026-12-07): la sección se medía solo con esta práctica. Si fue menor
| en su primera pasantía, el backend exige conservarlo, y su error caía en un
| campo escondido.
*/

type ConEstudiante = { pasante: EstudianteData }

interface Caso {
  nacimiento: string
  fechaInicio: string
  primerInicio?: string | null
  representante?: string | null
  /** El error que devolvió el backend en el nombre del representante. */
  errorDelBackend?: string
}

function Formulario({ nacimiento, fechaInicio, primerInicio, representante = null, errorDelBackend }: Caso) {
  const form = useForm<ConEstudiante>({
    defaultValues: { pasante: { ...ESTUDIANTE_VACIO, fecha_nacimiento: nacimiento, representante_nombre: representante } },
  })
  const { setError } = form

  useEffect(() => {
    if (errorDelBackend) setError('pasante.representante_nombre', { type: 'server', message: errorDelBackend })
  }, [errorDelBackend, setError])

  return (
    <FormProvider {...form}>
      <CamposEquidad fechaInicio={fechaInicio} primerInicio={primerInicio} />
    </FormProvider>
  )
}

const pintar = (caso: Caso) =>
  render(
    <MantineProvider theme={theme} env="test">
      <Formulario {...caso} />
    </MantineProvider>,
  )

const seccion = () => screen.queryByText('Representante legal')

// Cumple 18 el 20 de diciembre de 2026.
const NACIMIENTO = '2008-12-20'

describe('CamposEquidad', () => {
  it('menor al empezar esta práctica: pide al representante', () => {
    pintar({ nacimiento: NACIMIENTO, fechaInicio: '2026-12-07' })

    expect(seccion()).toBeTruthy()
    expect(screen.getByText('Es menor de edad al empezar la práctica.')).toBeTruthy()
  })

  it('mayor ahora pero menor en su primera pasantía: lo conserva aunque el nombre esté vacío', () => {
    pintar({ nacimiento: NACIMIENTO, fechaInicio: '2027-03-01', primerInicio: '2026-12-07' })

    expect(seccion()).toBeTruthy()
    expect(screen.getByText('Era menor de edad en su pasantía del 07/12/2026: el representante se conserva.')).toBeTruthy()
  })

  it('mayor en todas: sin representante, no hay sección', () => {
    pintar({ nacimiento: NACIMIENTO, fechaInicio: '2027-03-01', primerInicio: '2027-01-04' })

    expect(seccion()).toBeNull()
  })

  it('mayor con un representante ya anotado: es opcional', () => {
    pintar({ nacimiento: '2003-05-20', fechaInicio: '2027-03-01', representante: 'Rosa Cortez' })

    expect(screen.getByText('Es mayor de edad: el representante es opcional.')).toBeTruthy()
  })

  it('un error del backend en el representante se ve, aunque el formulario no lo esperara', async () => {
    pintar({ nacimiento: NACIMIENTO, fechaInicio: '2027-03-01', errorDelBackend: 'Era menor de edad al empezar su pasantía del 07/12/2026: registre a su representante.' })

    expect(await screen.findByText('Era menor de edad al empezar su pasantía del 07/12/2026: registre a su representante.')).toBeTruthy()
  })
})
