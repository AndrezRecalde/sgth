// @vitest-environment jsdom
import { useState } from 'react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormProvider, useForm } from 'react-hook-form'
import { theme } from '@/config/mantine.theme'
import { registroSchema, type RegistroFormData } from '../schemas/pasantia.schema'
import type { Pasante, PasanteEncontrado } from '../services/tiposPasantia'
import { ESTUDIANTE_VACIO } from '../utils/formulario'
import { BuscarEstudiante } from './BuscarEstudiante'
import { CamposEquidad } from './CamposEquidad'
import { CamposEstudiante } from './CamposEstudiante'

/*
| El primer paso del registro (docs/diseno-pasantias.md, 5.1 y 6.4). Revisión
| del #761 (2026-12-07): al buscar un documento nuevo después de uno que ya
| vino, el formulario se quedaba con los datos del anterior.
*/

const buscar = vi.fn()

vi.mock('../hooks/usePasantias', () => ({
  useBuscarPasante: () => ({ mutateAsync: buscar, isPending: false }),
}))

const MARIA: Pasante = {
  id: 4, tipo_documento: 'cedula', numero_documento: '0801234567', nombres: 'María José', apellidos: 'Quiñónez Cortez',
  nombre_completo: 'Quiñónez Cortez María José', genero: 'femenino', fecha_nacimiento: '2003-05-20',
  correo: 'maria@example.com', telefono: '0991234567',
  contacto_emergencia_nombre: 'Pedro Quiñónez', contacto_emergencia_parentesco: 'Padre', contacto_emergencia_telefono: '0997777777',
  tiene_discapacidad: false, tipo_discapacidad: null, tipo_discapacidad_etiqueta: null, porcentaje_discapacidad: null,
  autoidentificacion_etnica: 'afroecuatoriano', autoidentificacion_etnica_etiqueta: 'Afroecuatoriano/a',
  representante_nombre: 'Rosa Cortez', representante_documento: '0801111111', representante_parentesco: 'Madre',
  representante_telefono: '0990000000', primer_inicio: '2021-06-01',
}

const encontrado = (cambios: Partial<PasanteEncontrado> = {}): PasanteEncontrado => ({ pasante: null, servidor: null, pasantias: [], ...cambios })

/** El paso 0 de `RegistroPasantiaView`: la búsqueda y, si se puede seguir, los datos. */
function PasoEstudiante() {
  const form = useForm<RegistroFormData>({ resolver: zodResolver(registroSchema), defaultValues: { pasante: ESTUDIANTE_VACIO } })
  const [hallado, setHallado] = useState<PasanteEncontrado | null>(null)
  const [cargadoDe, setCargadoDe] = useState<number | null>(null)

  return (
    <FormProvider {...form}>
      <BuscarEstudiante encontrado={hallado} onEncontrado={setHallado} cargadoDe={cargadoDe} onCargado={setCargadoDe} />
      {hallado && !hallado.servidor && (
        <>
          <CamposEstudiante />
          <CamposEquidad fechaInicio="2026-12-07" primerInicio={hallado.pasante?.primer_inicio} />
        </>
      )}
    </FormProvider>
  )
}

const pintar = () =>
  render(
    <MantineProvider theme={theme} env="test">
      <PasoEstudiante />
    </MantineProvider>,
  )

// Por el comienzo: el asterisco de los obligatorios va dentro de la etiqueta.
const casilla = (etiqueta: string) => screen.getByLabelText(new RegExp(`^${etiqueta}`)) as HTMLInputElement
const valor = (etiqueta: string) => casilla(etiqueta).value

async function buscarDocumento(numero: string, respuesta: PasanteEncontrado) {
  buscar.mockResolvedValueOnce(respuesta)
  fireEvent.change(casilla('Número'), { target: { value: numero } })
  fireEvent.click(screen.getByRole('button', { name: 'Buscar' }))
  await vi.waitFor(() => expect(buscar).toHaveBeenLastCalledWith(numero))
}

beforeEach(() => {
  buscar.mockReset()
})

describe('BuscarEstudiante', () => {
  it('carga los datos del que ya vino', async () => {
    pintar()
    await buscarDocumento('0801234567', encontrado({ pasante: MARIA }))

    await screen.findByText('Ya estuvo en la institución')
    expect(valor('Nombres')).toBe('María José')
    expect(valor('Correo')).toBe('maria@example.com')
    expect(valor('Nombre del representante')).toBe('Rosa Cortez')
  })

  it('un documento nuevo después de uno que ya vino no se queda con sus datos', async () => {
    pintar()
    await buscarDocumento('0801234567', encontrado({ pasante: MARIA }))
    await screen.findByText('Ya estuvo en la institución')

    await buscarDocumento('0809999999', encontrado())
    await screen.findByText('No está registrado: complete sus datos.')

    expect(valor('Número')).toBe('0809999999')
    expect(valor('Nombres')).toBe('')
    expect(valor('Apellidos')).toBe('')
    expect(valor('Correo')).toBe('')
    expect(valor('Contacto de emergencia')).toBe('')
    expect(screen.queryByLabelText(/^Nombre del representante/)).toBeNull()
  })

  it('volver a buscar el mismo documento nuevo conserva lo escrito', async () => {
    pintar()
    await buscarDocumento('0809999999', encontrado())
    await screen.findByText('No está registrado: complete sus datos.')
    fireEvent.change(casilla('Nombres'), { target: { value: 'Luis' } })

    await buscarDocumento('0809999999', encontrado())

    expect(valor('Nombres')).toBe('Luis')
  })

  it('si es un servidor con vínculo vigente, lo dice y no pide sus datos', async () => {
    pintar()
    await buscarDocumento('1700000001', encontrado({ servidor: 'Jefe Ana' }))

    await screen.findByText('Es un servidor con vínculo vigente')
    expect(screen.queryByLabelText(/^Nombres/)).toBeNull()
  })

  it('si la búsqueda falla, no deja un rechazo sin atrapar', async () => {
    // El hook lo notifica; si el rechazo escapara, Vitest daría la prueba por fallida.
    buscar.mockRejectedValueOnce(new Error('Sin conexión'))
    pintar()
    fireEvent.change(casilla('Número'), { target: { value: '0801234567' } })
    fireEvent.click(screen.getByRole('button', { name: 'Buscar' }))

    await vi.waitFor(() => expect(buscar).toHaveBeenCalledOnce())
    expect(screen.queryByText('No está registrado: complete sus datos.')).toBeNull()
  })
})
