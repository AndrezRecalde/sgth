// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { TableAction } from '@/components/ui/TableActions'
import { TONO_DESVINCULACION } from '../utils/estadoDesvinculacion'
import { DesvinculacionDetalleDrawer } from './DesvinculacionDetalleDrawer'
import { getBienesDeLaSalidaColumns } from './bienesDeLaSalida.columns'

/*
| El detalle de una desvinculación era un modal sin pie, que solo se cerraba
| con la X; cada paso, un `Paper` a mano con el nombre en un `Text` en negrita;
| y los bienes, filas de `Group` con un botón suelto en cada una (revisión de
| diseño de Acciones de Personal, 2026-12-02).
*/

const DETALLE = {
  id: 9,
  servidor: 'Mina Quiñónez Luis',
  estado: 'abierta',
  fecha_salida: '2026-11-30',
  causal: 'Renuncia voluntaria',
  acto: 'AP-2026-0101',
  tipo_nombramiento: 'Nombramiento permanente',
  pasos: [
    {
      paso: 'bienes',
      etiqueta: 'Devolución de bienes',
      estado: 'pendiente',
      responsable: 'Tecnologías de la Información',
      detalle: 'Le queda un equipo a cargo.',
      se_marca: false,
      lo_marca_el_director: false,
      bienes: [{ asignacion_id: 3, bien: 'Laptop Dell Latitude', codigo: 'GADPE-TI-0456', numero_serie: 'SN123', fecha_asignacion: '2025-02-01' }],
    },
  ],
}

vi.mock('../hooks/useDesvinculaciones', () => ({
  useDesvinculacion: () => ({ data: DETALLE, isLoading: false, error: null, refetch: () => {} }),
  useMarcarPaso: () => ({ mutate: () => {}, isPending: false }),
  usePagosDeLaSalida: () => ({}),
  useDevolverBien: () => ({ mutateAsync: () => Promise.resolve(), isPending: false }),
}))
vi.mock('@/hooks/useAuth', () => ({ useAuth: () => ({ hasPermiso: () => true }) }))

const pintar = () =>
  render(
    <MantineProvider theme={theme} env="test">
      <DesvinculacionDetalleDrawer desvinculacionId={9} onClose={() => {}} />
    </MantineProvider>,
  )

describe('DesvinculacionDetalleDrawer', () => {
  it('la cabecera dice de quién es', () => {
    pintar()

    expect(screen.getByText('Desvinculación')).toBeTruthy()
    expect(screen.getByText('Mina Quiñónez Luis')).toBeTruthy()
  })

  it('cada paso titula con un encabezado, no con un texto en negrita', () => {
    pintar()

    expect(screen.getByRole('heading', { name: 'Devolución de bienes' })).toBeTruthy()
  })

  it('se cierra con «Cerrar», no solo con la X', () => {
    pintar()

    expect(screen.getByRole('button', { name: 'Cerrar' })).toBeTruthy()
  })
})

// `mantine-datatable` no pinta filas en jsdom: las columnas se prueban por su fábrica.
describe('getBienesDeLaSalidaColumns', () => {
  const bien = DETALLE.pasos[0].bienes[0]

  it('la devolución va en el menú de la fila, en la última columna de 50', () => {
    const columnas = getBienesDeLaSalidaColumns({ cancelada: false, onDevolver: () => {} })
    const acciones = columnas.at(-1)!

    expect(acciones.accessor).toBe('acciones')
    expect(acciones.width).toBe(50)
    const menu = acciones.render!(bien, 0) as React.ReactElement<{ actions: TableAction[] }>
    expect(menu.props.actions[0]).toMatchObject({ label: 'Registrar la devolución', disabled: false })
  })

  it('cancelada la desvinculación, la devolución se deshabilita y no se esconde', () => {
    const acciones = getBienesDeLaSalidaColumns({ cancelada: true, onDevolver: () => {} }).at(-1)!
    const menu = acciones.render!(bien, 0) as React.ReactElement<{ actions: TableAction[] }>

    expect(menu.props.actions[0].disabled).toBe(true)
    expect(menu.props.actions[0].hidden).toBeUndefined()
  })
})

describe('TONO_DESVINCULACION', () => {
  it('la cancelada terminó porque se anuló la cesación: danger (regla 06)', () => {
    expect(TONO_DESVINCULACION.cancelada).toBe('danger')
  })
})
