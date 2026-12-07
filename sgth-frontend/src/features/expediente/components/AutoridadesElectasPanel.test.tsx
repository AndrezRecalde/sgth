// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { AutoridadElecta, AutoridadEntrante } from '../services/autoridadElectaService'
import { AutoridadesElectasPanel } from './AutoridadesElectasPanel'

/*
| La revisión de diseño de Acciones de Personal (2026-12-02) encontró en esta
| pestaña tres cosas:
|
| - Los avisos mandaban a donde no se puede: el ámbar, a «Nueva acción de
|   personal», que ya no ofrece las clases de autoridad electa; el rojo, a
|   registrar a mano una asunción definitiva que solo nace del cese.
| - Sin nadie en funciones, el estado vacío no advertía que ninguna acción se
|   puede suscribir, ni ofrecía registrar el inicio del período.
| - Si fallaba la lista de quienes entran, un aviso sin título ni «Reintentar»
|   ocupaba el lugar de los avisos «Antes de que entre…», que salen de ella.
*/

/** Lo que el panel mira de cada `useQuery`. */
interface Consulta<T> {
  data: T
  isLoading: boolean
  error: unknown
  refetch: () => void
}

const consultas = vi.hoisted(() => ({
  autoridades: undefined as Consulta<AutoridadElecta[]> | undefined,
  entrantes: undefined as Consulta<AutoridadEntrante[]> | undefined,
}))

vi.mock('../hooks/useAutoridadesElectas', () => ({
  useAutoridadesElectas: () => consultas.autoridades,
  useAutoridadesEntrantes: () => consultas.entrantes,
}))

const permisos = vi.hoisted(() => ({ preparar: true }))

vi.mock('../hooks/usePuedePrepararAccion', () => ({
  usePuedePrepararAcciones: () => () => permisos.preparar,
}))
vi.mock('../hooks/usePuedeRegistrarActoDeAutoridad', () => ({
  usePuedeRegistrarActoDeAutoridad: () => true,
}))

// Consultan la API; aquí no hacen falta. El del inicio del período solo dice
// si se abrió.
vi.mock('./InicioDelPeriodoModal', () => ({
  InicioDelPeriodoModal: ({ opened }: { opened: boolean }) => (opened ? <p>Formulario del inicio del período</p> : null),
}))
vi.mock('./AccionPersonalDetalleDrawer', () => ({ AccionPersonalDetalleDrawer: () => null }))
vi.mock('./CesacionDeAutoridadModal', () => ({ CesacionDeAutoridadModal: () => null }))
vi.mock('./FinDelPeriodoModal', () => ({ FinDelPeriodoModal: () => null }))
vi.mock('./LicenciaDelConsejoModal', () => ({ LicenciaDelConsejoModal: () => null }))
vi.mock('./SubrogacionPorLeyModal', () => ({ SubrogacionPorLeyModal: () => null }))
vi.mock('./VacacionesDeAutoridadModal', () => ({ VacacionesDeAutoridadModal: () => null }))

function consulta<T>(data: T, extra: Partial<Consulta<T>> = {}): Consulta<T> {
  return { data, isLoading: false, error: null, refetch: vi.fn(), ...extra }
}

const autoridad = (o: Partial<AutoridadElecta> = {}): AutoridadElecta => ({
  contrato_id: 1,
  servidor: { id: 10, nombre: 'Mendoza Andrade Lucía', cedula: null },
  puesto_id: 1,
  dignidad: 'Prefecto/a',
  unidad: 'Prefectura',
  desde: '2023-05-14',
  hasta: '2027-05-13',
  dias_restantes: 162,
  credencial: 'CNE-2023-0012',
  designacion: null,
  inicio: null,
  puede_fijar_fin: false,
  cese: null,
  siguiente: null,
  sucesor: null,
  ausencia: null,
  subrogacion: null,
  asuncion: null,
  es_prefecto: true,
  ...o,
})

const prefecto = autoridad()
const viceprefecto = autoridad({
  contrato_id: 2,
  servidor: { id: 11, nombre: 'Cortez Valencia Jorge', cedula: null },
  puesto_id: 2,
  dignidad: 'Viceprefecto/a',
  es_prefecto: false,
})

function pintar({
  autoridades = [] as AutoridadElecta[],
  entrantes = consulta<AutoridadEntrante[]>([]),
} = {}) {
  consultas.autoridades = consulta(autoridades)
  consultas.entrantes = entrantes

  return render(
    <MantineProvider theme={theme} env="test">
      <AutoridadesElectasPanel />
    </MantineProvider>,
  )
}

beforeEach(() => {
  permisos.preparar = true
})

describe('AutoridadesElectasPanel', () => {
  describe('sin nadie en funciones', () => {
    it('advierte que ninguna acción se puede suscribir y ofrece registrar el inicio del período', () => {
      pintar()

      expect(screen.getByText('No hay autoridades electas en funciones')).toBeTruthy()
      expect(screen.getByText(/ninguna acción de personal se puede suscribir/)).toBeTruthy()

      // Uno solo: el de arriba se va, porque el del vacío dice por qué urge.
      const botones = screen.getAllByRole('button', { name: 'Registrar inicio del período' })
      expect(botones).toHaveLength(1)
      // Y la subrogación por ley no cabe sin Prefecto ni Viceprefecto.
      expect(screen.queryByRole('button', { name: 'Registrar subrogación por ley' })).toBeNull()

      fireEvent.click(botones[0])
      expect(screen.getByText('Formulario del inicio del período')).toBeTruthy()
    })

    it('sin permiso para preparar, advierte igual pero no ofrece el botón', () => {
      permisos.preparar = false
      pintar()

      expect(screen.getByText(/ninguna acción de personal se puede suscribir/)).toBeTruthy()
      expect(screen.queryByRole('button', { name: 'Registrar inicio del período' })).toBeNull()
    })
  })

  it('sin Viceprefecto, manda al botón de esta pestaña y no a «Nueva acción de personal»', () => {
    pintar({ autoridades: [prefecto] })

    const aviso = screen.getByText(/Regístrelo con «Registrar inicio del período», en esta misma pestaña/)
    expect(aviso.textContent).toContain('«Elección popular»')
    expect(aviso.textContent).toContain('«Designación del Consejo Provincial»')
    expect(screen.queryByText(/Nueva acción de personal/)).toBeNull()
  })

  /*
  | Es el Viceprefecto quien subroga al Prefecto: sin uno de los dos, el botón
  | abría un formulario que el backend rechazaba al guardar (revisión del
  | 2026-12-07). Deshabilitado y no escondido, porque lo impide el estado.
  */
  describe('el botón de la subrogación por ley', () => {
    const boton = () => screen.getByRole('button', { name: 'Registrar subrogación por ley' })

    it('con Prefecto y Viceprefecto, se puede pulsar', () => {
      pintar({ autoridades: [prefecto, viceprefecto] })

      expect(boton().hasAttribute('disabled')).toBe(false)
    })

    it('sin Viceprefecto, no', () => {
      pintar({ autoridades: [prefecto] })

      expect(boton().hasAttribute('disabled')).toBe(true)
    })

    it('sin Prefecto, tampoco', () => {
      pintar({ autoridades: [viceprefecto] })

      expect(boton().hasAttribute('disabled')).toBe(true)
    })
  })

  it('sin Prefecto ni asunción en curso, no pide registrar la asunción a mano', () => {
    pintar({ autoridades: [viceprefecto] })

    const aviso = screen.getByText(/asunción definitiva que no se registra a mano/)
    expect(aviso.textContent).toContain('«Lo que sigue»')
    expect(aviso.textContent).not.toMatch(/registre la asunción/)
  })

  it('si falla la lista de quienes entran, lo dice con título, el motivo y «Reintentar»', () => {
    const refetch = vi.fn()
    pintar({
      autoridades: [prefecto, viceprefecto],
      entrantes: consulta<AutoridadEntrante[]>([], {
        error: { response: { data: { mensaje: 'Error interno del servidor.' } } },
        refetch,
      }),
    })

    expect(screen.getByText('No se pudieron cargar las autoridades que entran')).toBeTruthy()
    // El mensaje del servidor, y qué no significa que falten los avisos.
    const motivo = screen.getByText(/Error interno del servidor\./)
    expect(motivo.textContent).toContain('«Antes de que entre…»')

    fireEvent.click(screen.getByRole('button', { name: 'Reintentar' }))
    expect(refetch).toHaveBeenCalledOnce()
  })
})
