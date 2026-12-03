// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { z } from 'zod/v4'
import { theme } from '@/config/mantine.theme'
import { MovimientoModal } from './MovimientoModal'

/*
| El 422 del backend al guardar una acción de personal solo salía en un aviso
| rojo: con unos treinta campos repartidos en dos pasos, quien registraba
| tenía que adivinar cuál estaba mal (revisión de diseño de Acciones de
| Personal, 2026-12-02). Ahora cada error cae en su campo y, si es del paso de
| la clase, el formulario vuelve a él.
|
| Lo que se prueba es el modal: el esquema, el catálogo y los bloques de campos
| se sustituyen por lo mínimo para llegar a enviar.
*/

let errorDelServidor: unknown = null

vi.mock('../hooks/useGuardarAccionPersonal', () => ({
  useGuardarAccionPersonal: () => ({
    mutate: (_datos: unknown, opciones?: { onError?: (e: unknown) => void }) => opciones?.onError?.(errorDelServidor),
    isPending: false,
  }),
  tituloDelFalloAlGuardar: () => 'No se pudo registrar la acción de personal',
}))

vi.mock('../hooks/useCatalogoAcciones', () => ({
  useCatalogoAcciones: () => ({ data: { familias: [], clases: [] }, isPending: false, isError: false }),
}))

// Dos clases: el formulario arranca en el paso de elegirla.
vi.mock('../utils/catalogoAcciones', () => ({
  clasesDisponibles: () => [{ codigo: 'traslado', causales: [] }, { codigo: 'licencia', causales: [] }],
  buscarClase: () => undefined,
  causalesDisponibles: () => [],
}))

vi.mock('../schemas/movimiento.schema', () => ({
  crearMovimientoSchema: () => z.object({
    clase: z.string().optional(),
    causal: z.string().nullable().optional(),
    descripcion: z.string().optional(),
  }),
}))

vi.mock('../utils/movimientoIniciales', () => ({ VALORES_EN_BLANCO: {}, valoresDelBorrador: () => ({}) }))

vi.mock('./MovimientoPasoTipo', () => ({
  MovimientoPasoTipo: ({ onContinuar }: { onContinuar: () => void }) => (
    <button type="button" onClick={onContinuar}>Continuar al detalle</button>
  ),
}))
vi.mock('./MovimientoDatosDelActo', () => ({ MovimientoDatosDelActo: () => <p>Datos del acto</p> }))
vi.mock('./SituacionActualPanel', () => ({ SituacionActualPanel: () => null }))
vi.mock('./MovimientoSituacionPropuesta', () => ({ MovimientoSituacionPropuesta: () => null }))
vi.mock('./AvisoBienesDeLaSalida', () => ({ AvisoBienesDeLaSalida: () => null }))
vi.mock('./MovimientoDatosAdenda', () => ({ MovimientoDatosAdenda: () => null }))
vi.mock('./MovimientoDatosCambioObrero', () => ({ MovimientoDatosCambioObrero: () => null }))
vi.mock('./MovimientoPlazoParaPresentarse', () => ({ MovimientoPlazoParaPresentarse: () => null }))

const error422 = (errores: Record<string, string[]>) => ({
  isAxiosError: true,
  response: { status: 422, data: { mensaje: 'Datos no válidos', errores } },
})

const enviarDesdeElDetalle = async () => {
  render(
    <MantineProvider theme={theme} env="test">
      <MovimientoModal opened onClose={() => {}} servidorId={1} />
    </MantineProvider>,
  )

  fireEvent.click(screen.getByText('Continuar al detalle'))
  await screen.findByText('Datos del acto')
  fireEvent.click(screen.getByRole('button', { name: 'Registrar en borrador' }))
}

describe('MovimientoModal · el error del servidor, a su campo', () => {
  it('un error de un campo del detalle se cuenta en el aviso, sin salir del paso', async () => {
    errorDelServidor = error422({ descripcion: ['Explique por qué se traslada.'] })

    await enviarDesdeElDetalle()

    expect(await screen.findByText(/hay 1 dato que/)).toBeTruthy()
    expect(screen.getByText('Datos del acto')).toBeTruthy()
  })

  it('un error en la causal vuelve al paso de la clase', async () => {
    errorDelServidor = error422({ causal: ['Esa causal no cabe con este nombramiento.'] })

    await enviarDesdeElDetalle()

    expect(await screen.findByText('Continuar al detalle')).toBeTruthy()
    expect(screen.queryByText('Datos del acto')).toBeNull()
  })
})
