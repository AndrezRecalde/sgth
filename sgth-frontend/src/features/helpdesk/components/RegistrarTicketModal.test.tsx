// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import permisosPorRol from '@/test/permisos-por-rol.json'
import { theme } from '@/config/mantine.theme'
import { useAuthStore } from '@/store/auth.store'
import type { CatalogosHelpdesk, ProblemaOfrecido } from '../services/tipos'
import type { EquipoParaMantenimiento } from './MantenimientoDelTicket'
import { RegistrarTicketModal } from './RegistrarTicketModal'

/*
| TIC registra el ticket de quien llamó o vino. El interruptor «Es un problema
| frecuente» (2026-12-14) decide qué se llena: encendido, el problema y lo
| que contó; apagado, la categoría, el asunto y la descripción. Quien reparte
| puede, con «Asignarlo ahora a un técnico», dejarlo ya asignado.
|
| «Es un mantenimiento» (2026-12-18): el equipo es obligatorio y quien lo pide
| sale de él, su custodio o el Jefe de TIC; el tipo previsto viaja al ticket.
*/

const RESPALDO: ProblemaOfrecido = {
  id: 3, nombre: 'No llega el correo', descripcion: 'El correo institucional no recibe mensajes.', categoria_id: 5,
  categoria: 'Correo institucional', unidad_tic: 'Redes', prioridad: 'alta', tipo_ticket: 'incidente',
}

const JEFE = { servidor_id: 8, nombre: 'Mariana Estupiñán', es_usted: false }
const mocks = vi.hoisted(() => ({ problemas: [] as ProblemaOfrecido[], registrar: vi.fn(), jefe: null as CatalogosHelpdesk['jefe_tic'] }))
vi.mock('../hooks/useTickets', () => ({
  useCatalogosHelpdesk: () => ({
    data: {
      categorias: [{ id: 5, nombre: 'Correo institucional', es_hardware: false, descripcion: null, unidad_tic_id: 45 }],
      problemas: mocks.problemas,
      prioridades: [{ valor: 'media', etiqueta: 'Media' }, { valor: 'alta', etiqueta: 'Alta' }],
      subunidades: [{ id: 45, nombre: 'Redes' }, { id: 47, nombre: 'Soporte Técnico' }],
      tecnicos: [
        { id: 21, nombre: 'Jorge Quiñónez', unidad_tic_id: 47, en_curso: 4 },
        { id: 22, nombre: 'Luis Cortez', unidad_tic_id: 45, en_curso: 1 },
      ],
      jefe_tic: mocks.jefe,
    },
  }),
}))
vi.mock('../hooks/useTicketsTic', () => ({ useTicketTicMutations: () => ({ registrar: { isPending: false, mutateAsync: mocks.registrar } }) }))
vi.mock('@/features/expediente/components/BuscarServidorSelect', () => ({
  BuscarServidorSelect: ({ onChange, error }: { onChange: (id: number) => void; error?: string }) => (
    <>
      <button type="button" onClick={() => onChange(15)}>Elegir servidor</button>
      {error && <p>{error}</p>}
    </>
  ),
}))
// Un equipo con custodio y uno de la bodega de TIC, sin él.
vi.mock('@/features/inventario-ti/components/BuscarEquipoSelect', () => ({
  BuscarEquipoSelect: ({ onChange, error }: { onChange: (id: number, texto: string, bien: unknown) => void; error?: string }) => (
    <>
      <button type="button" onClick={() => onChange(756, '903001 · Computador', { id: 756, custodio: { servidor_id: 15, nombre: 'Cortez Paola' } })}>
        Elegir equipo con custodio
      </button>
      <button type="button" onClick={() => onChange(757, '903002 · Computador', { id: 757, custodio: null })}>Elegir equipo de bodega</button>
      {error && <p>{error}</p>}
    </>
  ),
}))

function abrir(rol: keyof typeof permisosPorRol = 'jefe-tic', mantenimiento?: { equipo?: EquipoParaMantenimiento }) {
  useAuthStore.setState({
    isAuthenticated: true,
    usuario: { id: 1, email: `prueba.${rol}@gadpe.test`, roles: [rol], permisos: permisosPorRol[rol] },
  })
  render(
    <MantineProvider theme={theme} env="test">
      <RegistrarTicketModal opened onClose={() => {}} onCreado={() => {}} mantenimiento={mantenimiento} />
    </MantineProvider>,
  )
}

const interruptor = () => screen.getByRole('switch', { name: /Es un problema frecuente/ })
const asignarAhora = () => screen.queryByRole('switch', { name: /Asignarlo ahora/ })
/** El campo que se escribe o se elige, no el interruptor, que también dice «problema frecuente». */
const campo = (etiqueta: string) => screen.queryAllByLabelText(etiqueta, { exact: false })
  .find((el) => ['INPUT', 'TEXTAREA'].includes(el.tagName) && el.getAttribute('type') !== 'checkbox') ?? null
const escribir = (etiqueta: string, valor: string) => fireEvent.change(campo(etiqueta) as HTMLElement, { target: { value: valor } })

beforeEach(() => {
  mocks.problemas = [RESPALDO]
  mocks.jefe = JEFE
  mocks.registrar.mockReset().mockResolvedValue({ id: 9 })
})
afterEach(cleanup)

describe('Registrar un ticket · el interruptor del problema frecuente', () => {
  it('apagado, se llena la categoría, el asunto y la descripción', () => {
    abrir()

    expect((interruptor() as HTMLInputElement).checked).toBe(false)
    expect(campo('Categoría')).toBeTruthy()
    expect(campo('Asunto')).toBeTruthy()
    expect(campo('¿Qué pasa?')).toBeTruthy()
    expect(campo('Problema frecuente')).toBeNull()
  })

  it('encendido, solo el problema y lo que contó', () => {
    abrir()
    fireEvent.click(interruptor())

    expect(campo('Problema frecuente')).toBeTruthy()
    expect(campo('Lo que contó')).toBeTruthy()
    expect(campo('Categoría')).toBeNull()
    expect(campo('Asunto')).toBeNull()
    expect(campo('¿Qué pasa?')).toBeNull()
  })

  it('encendido, pide el problema junto con quién pide la ayuda, en el mismo intento', async () => {
    abrir()
    fireEvent.click(interruptor())
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    expect(await screen.findByText('Elija el problema frecuente')).toBeTruthy()
    expect(screen.getByText('Elija quién pide la ayuda')).toBeTruthy()
    expect(mocks.registrar).not.toHaveBeenCalled()
  })

  it('apagado, marca la categoría y el asunto sin esperar a que se elija quién pide', async () => {
    abrir()
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    expect(await screen.findByText('Elija quién pide la ayuda')).toBeTruthy()
    expect(screen.getByText('Elija de qué se trata')).toBeTruthy()
    expect(screen.getByText(/Resuma el problema/)).toBeTruthy()
    expect(mocks.registrar).not.toHaveBeenCalled()
  })

  it('con el problema elegido, manda el problema y su prioridad, no el formulario libre', async () => {
    abrir()
    fireEvent.click(screen.getByText('Elegir servidor'))
    fireEvent.click(interruptor())
    fireEvent.click(campo('Problema frecuente') as HTMLElement)
    fireEvent.click(await screen.findByRole('option', { name: 'No llega el correo' }))
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    await waitFor(() => expect(mocks.registrar).toHaveBeenCalledTimes(1))
    expect(mocks.registrar.mock.calls[0][0]).toEqual({
      servidor_id: 15, prioridad: 'alta', bien_informatico_id: null, archivo: null, problema_frecuente_id: 3, comentario: null,
    })
  })

  it('sin problemas frecuentes configurados, no hay interruptor', () => {
    mocks.problemas = []
    abrir()

    expect(screen.queryByRole('switch', { name: /Es un problema frecuente/ })).toBeNull()
    expect(campo('Asunto')).toBeTruthy()
  })
})

describe('Registrar un ticket · asignarlo ahora a un técnico', () => {
  it('apagado no pide técnico; encendido, lo pide', async () => {
    abrir('coordinador-mesa-ayuda')

    expect(campo('Técnico')).toBeNull()
    fireEvent.click(asignarAhora() as HTMLElement)
    expect(campo('Técnico')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))
    expect(await screen.findByText('Elija el técnico')).toBeTruthy()
    expect(mocks.registrar).not.toHaveBeenCalled()
  })

  it('pone primero a los técnicos del área de la categoría y manda el elegido', async () => {
    abrir('coordinador-mesa-ayuda')
    fireEvent.click(screen.getByText('Elegir servidor'))
    fireEvent.click(campo('Categoría') as HTMLElement)
    fireEvent.click(await screen.findByRole('option', { name: 'Correo institucional' }))
    escribir('Asunto', 'No llega el correo')
    escribir('¿Qué pasa?', 'Desde ayer no recibe mensajes en su correo.')
    fireEvent.click(asignarAhora() as HTMLElement)
    fireEvent.click(campo('Técnico') as HTMLElement)

    const opciones = (await screen.findAllByRole('option')).map((o) => o.textContent)
    expect(opciones[0]).toBe('Luis Cortez · 1 en curso')
    fireEvent.click(screen.getByRole('option', { name: /Jorge Quiñónez/ }))
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    await waitFor(() => expect(mocks.registrar).toHaveBeenCalledTimes(1))
    expect(mocks.registrar.mock.calls[0][0]).toMatchObject({ servidor_id: 15, categoria_id: 5, tecnico_id: 21 })
  })

  it('apagado, no manda técnico', async () => {
    abrir('coordinador-mesa-ayuda')
    fireEvent.click(screen.getByText('Elegir servidor'))
    fireEvent.click(interruptor())
    fireEvent.click(campo('Problema frecuente') as HTMLElement)
    fireEvent.click(await screen.findByRole('option', { name: 'No llega el correo' }))
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    await waitFor(() => expect(mocks.registrar).toHaveBeenCalledTimes(1))
    expect(mocks.registrar.mock.calls[0][0]).not.toHaveProperty('tecnico_id')
  })

  it('quien no reparte no ve el interruptor', () => {
    abrir('tecnico-dtic')
    expect(asignarAhora()).toBeNull()
  })
})

describe('Registrar un ticket · es un mantenimiento', () => {
  const esMantenimiento = () => screen.getByRole('switch', { name: /Es un mantenimiento/ })
  const llenarLoLibre = async () => {
    fireEvent.click(campo('Categoría') as HTMLElement)
    fireEvent.click(await screen.findByRole('option', { name: 'Correo institucional' }))
    escribir('Asunto', 'Repotenciación del computador')
    escribir('¿Qué pasa?', 'Cambio del disco a SSD y más memoria.')
  }

  it('encendido, pide el equipo y no quién pide la ayuda', async () => {
    abrir()
    fireEvent.click(esMantenimiento())

    expect(screen.queryByText('Elegir servidor')).toBeNull()
    await llenarLoLibre()
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    expect(await screen.findByText('Elija el equipo del mantenimiento')).toBeTruthy()
    expect(mocks.registrar).not.toHaveBeenCalled()
  })

  it('lo pide el custodio del equipo, con el tipo previsto', async () => {
    abrir('coordinador-mesa-ayuda')
    fireEvent.click(esMantenimiento())
    fireEvent.click(screen.getByText('Elegir equipo con custodio'))

    expect(screen.getByText(/Lo pide su custodio, Cortez Paola/)).toBeTruthy()
    fireEvent.click(screen.getByRole('radio', { name: 'Repotenciación' }))
    await llenarLoLibre()
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    await waitFor(() => expect(mocks.registrar).toHaveBeenCalledTimes(1))
    expect(mocks.registrar.mock.calls[0][0]).toMatchObject({
      servidor_id: 15, bien_informatico_id: 756, tipo_mantenimiento: 'repotenciacion', categoria_id: 5,
    })
  })

  it('el equipo sin custodio lo pide el Jefe de TIC, y se dice que se cierra al resolverlo', async () => {
    abrir()
    fireEvent.click(esMantenimiento())
    fireEvent.click(screen.getByText('Elegir equipo de bodega'))

    expect(screen.getByText(/lo pide el Jefe de TIC, Mariana Estupiñán, y se cierra al resolverlo/)).toBeTruthy()
    await llenarLoLibre()
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    await waitFor(() => expect(mocks.registrar).toHaveBeenCalledTimes(1))
    expect(mocks.registrar.mock.calls[0][0]).toMatchObject({ servidor_id: 8, bien_informatico_id: 757, tipo_mantenimiento: 'correctivo' })
  })

  it('sin custodio ni jefe en la estructura, no manda nada', async () => {
    mocks.jefe = null
    abrir()
    fireEvent.click(esMantenimiento())
    fireEvent.click(screen.getByText('Elegir equipo de bodega'))
    await llenarLoLibre()
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    expect(await screen.findByText(/no hay a nombre de quién pedirlo/)).toBeTruthy()
    expect(mocks.registrar).not.toHaveBeenCalled()
  })

  it('desde la ficha del equipo abre con el interruptor y el equipo puestos', async () => {
    abrir('jefe-tic', { equipo: { id: 756, texto: '903001 · Computador', custodio: { servidor_id: 15, nombre: 'Cortez Paola' } } })

    expect((esMantenimiento() as HTMLInputElement).checked).toBe(true)
    expect(screen.getByText(/Lo pide su custodio, Cortez Paola/)).toBeTruthy()
    await llenarLoLibre()
    fireEvent.click(screen.getByRole('button', { name: 'Registrar' }))

    await waitFor(() => expect(mocks.registrar).toHaveBeenCalledTimes(1))
    expect(mocks.registrar.mock.calls[0][0]).toMatchObject({ servidor_id: 15, bien_informatico_id: 756, tipo_mantenimiento: 'correctivo' })
  })
})
