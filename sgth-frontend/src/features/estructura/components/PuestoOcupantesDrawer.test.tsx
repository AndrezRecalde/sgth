// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import type { ReactElement, ReactNode } from 'react'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { TableAction } from '@/components/ui/TableActions'
import type { PuestoConRelaciones } from '@/types/api'
import { PuestoOcupantes } from './PuestoOcupacionCeldas'
import { PuestoOcupantesDrawer } from './PuestoOcupantesDrawer'
import { getPuestoColumns } from './puesto.columns'
import { puestoOcupanteColumns } from './puestoOcupante.columns'

/*
| La columna «Ocupantes» de la tabla de puestos traía los nombres. Ahora cuenta
| por modalidad, y los nombres se ven en «Ver ocupantes», desde el menú de la
| fila, para quien ve la estructura.
*/

const pintar = (nodo: ReactNode) => render(<MantineProvider theme={theme} env="test">{nodo}</MantineProvider>)

/** El espacio que no se parte: pega el «·» al grupo anterior y «C.I.» a su número. */
const DURO = String.fromCharCode(0xa0)

/** El texto de lo pintado, sin la hoja de estilos que Mantine pone al lado. */
const textoDe = (nodo: ReactNode) => {
  const { container } = pintar(<div data-testid="pintado">{nodo}</div>)
  return container.querySelector('[data-testid="pintado"]')?.textContent
}

const ROSA = {
  id: 11, nombre: 'Quiñónez Cortez Rosa', cedula: '0801111111', tipo_nombramiento: 'nombramiento_permanente',
  modalidad: 'Nombramiento Permanente', ocupa_plaza: true, es_reemplazo: false,
}

const ANALISTA: PuestoConRelaciones = {
  id: 1, tipo: 'plantilla', plazas: 5, plazas_ocupadas: 2, ocupado: true,
  cargo: { id: 1, nombre: 'Analista de TIC' },
  unidad_administrativa: { id: 3, nombre: 'Dirección de TIC' },
  ocupantes: [
    ROSA,
    {
      id: 12, nombre: 'Andrade Mina Luis', cedula: '0802222222', tipo_nombramiento: 'servicios_profesionales',
      modalidad: 'Servicios Profesionales', ocupa_plaza: false, es_reemplazo: false,
    },
    {
      id: 13, nombre: 'Ángulo Preciado Pedro', cedula: '0803333333', tipo_nombramiento: 'nombramiento_permanente',
      modalidad: 'Nombramiento Permanente', ocupa_plaza: true, es_reemplazo: false,
    },
  ],
}

const VACANTE: PuestoConRelaciones = { id: 2, tipo: 'plantilla', plazas: 5, plazas_ocupadas: 0, ocupado: false, ocupantes: [] }

describe('la columna «Ocupantes»', () => {
  it('cuenta por modalidad y no enseña los nombres', () => {
    expect(textoDe(<PuestoOcupantes puesto={ANALISTA} />)).toBe(`2 permanentes${DURO}· 1 profesional`)
    expect(screen.queryByText(/Quiñónez/)).toBeNull()
  })

  it('cada grupo va entero en su elemento y el «·» se pega al anterior', () => {
    pintar(<PuestoOcupantes puesto={ANALISTA} />)

    // La línea solo puede cortarse después del «·»: ni dentro de un grupo ni antes del separador.
    expect(screen.getByText('2 permanentes').tagName).toBe('SPAN')
    expect(screen.getByText('1 profesional').tagName).toBe('SPAN')
    expect(screen.getByText('2 permanentes').nextSibling?.textContent).toBe(`${DURO}· `)
  })

  it('sin nadie, dice «Vacante»', () => {
    pintar(<PuestoOcupantes puesto={VACANTE} />)

    expect(screen.getByText('Vacante')).toBeTruthy()
  })
})

describe('«Ver ocupantes» en el menú de la fila', () => {
  const nada = () => {}
  const verOcupantes = (puesto: PuestoConRelaciones, alVerOcupantes: (p: PuestoConRelaciones) => void = nada) => {
    // Quien solo consulta la estructura, sin gestionar ni traspasar puestos.
    const columnas = getPuestoColumns({
      alEditar: nada, alEliminar: nada, alVerPerfil: nada, alVerOcupantes, alTraspasar: nada, alRevisar: nada,
      puedeGestionar: false, puedeTraspasar: false,
    })
    const menu = columnas.at(-1)!.render!(puesto, 0) as ReactElement<{ actions: TableAction[] }>
    return menu.props.actions.find((a) => a.label === 'Ver ocupantes')!
  }

  it('la ve quien ve la pantalla, aunque no gestione puestos', () => {
    const accion = verOcupantes(ANALISTA)

    expect(accion.hidden).toBeFalsy()
    expect(accion.disabled).toBe(false)
  })

  it('en un puesto vacante sale apagada, no escondida (regla 06)', () => {
    const accion = verOcupantes(VACANTE)

    expect(accion.hidden).toBeFalsy()
    expect(accion.disabled).toBe(true)
  })

  it('abre los ocupantes de su fila', () => {
    const alVerOcupantes = vi.fn()
    verOcupantes(ANALISTA, alVerOcupantes).onClick()

    expect(alVerOcupantes).toHaveBeenCalledWith(ANALISTA)
  })
})

describe('PuestoOcupantesDrawer', () => {
  it('dice de qué puesto son, cuántos lo ocupan y cuántas plazas llenan', () => {
    pintar(<PuestoOcupantesDrawer opened onClose={() => {}} puesto={ANALISTA} />)

    expect(screen.getByText('Ocupantes del puesto')).toBeTruthy()
    expect(screen.getByText('Analista de TIC · Dirección de TIC')).toBeTruthy()
    // El mismo resumen de la columna, con sus grupos que no se parten.
    expect(screen.getByText('2 permanentes').parentElement?.textContent).toBe(`2 permanentes${DURO}· 1 profesional`)
    expect(screen.getByText('1 profesional').tagName).toBe('SPAN')
    expect(screen.getByText('2 de 5 ocupadas')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Cerrar' })).toBeTruthy()
  })
})

// `mantine-datatable` no pinta filas en jsdom: las columnas se prueban por su fábrica.
describe('las columnas de la lista de ocupantes', () => {
  const celda = (accessor: string, ocupante: typeof ROSA) => {
    const columna = puestoOcupanteColumns.find((c) => c.accessor === accessor)!
    return textoDe(columna.render!(ocupante, 0))
  }

  it('son dos, para que quepan en el cajón a 375 px, y ninguna con ancho fijo', () => {
    expect(puestoOcupanteColumns.map((c) => c.accessor)).toEqual(['nombre', 'modalidad'])
    expect(puestoOcupanteColumns.every((c) => c.width === undefined)).toBe(true)
  })

  it('el nombre lleva la cédula debajo, sin que «C.I.» se separe del número', () => {
    expect(celda('nombre', ROSA)).toBe(`Quiñónez Cortez RosaC.I.${DURO}0801111111`)
  })

  it('la modalidad va con su etiqueta entera y la plaza debajo', () => {
    expect(celda('modalidad', { ...ROSA, tipo_nombramiento: 'servicios_ocasionales', modalidad: 'Contrato de Servicios Ocasionales' }))
      .toBe('Contrato de Servicios OcasionalesOcupa una plaza')
  })

  it('dice si ocupa una plaza, si no la ocupa o si está en reemplazo', () => {
    expect(celda('modalidad', { ...ROSA, modalidad: 'Servicios Profesionales', ocupa_plaza: false }))
      .toBe('Servicios ProfesionalesNo ocupa plaza')
    expect(celda('modalidad', { ...ROSA, ocupa_plaza: false, es_reemplazo: true }))
      .toBe('Nombramiento PermanenteEn reemplazo')
  })
})
