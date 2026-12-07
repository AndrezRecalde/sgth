// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { ConsolidadoPermisoResponse } from '@/types/api'
import type { ParamsConsolidado } from '../hooks/useConsolidadoPermisos'
import { avisoSinLugar, ConsolidadoPermisosTab, textoSinResultados } from './ConsolidadoPermisosTab'

/*
| La revisión del #767 (2026-12-04) encontró que el filtro por lugar de trabajo
| dejaba fuera, sin decirlo, a quien no tiene uno de los tres lugares en su
| contrato vigente: la lista se leía como completa. Ahora el backend cuenta a
| esas personas (`sin_lugar`) y la pantalla lo dice, sobre la tabla o en el
| vacío. Además, en enfermedad los textos dicen «ausencias», como la columna,
| porque también cuentan los reposos médicos.
*/

const estado = vi.hoisted(() => ({
  datos: undefined as ConsolidadoPermisoResponse | undefined,
  refetch: (() => {}) as () => void,
}))

vi.mock('../hooks/useConsolidadoPermisos', () => ({
  useConsolidadoPermisos: (params: unknown) => ({
    data: params ? estado.datos : undefined,
    isFetching: false,
    error: null,
    refetch: estado.refetch,
  }),
  useExportarConsolidado: () => ({ exportar: () => {}, exportando: null }),
}))

// La barra de verdad consulta unidades y servidores; aquí basta el botón.
vi.mock('./ConsolidadoFiltros', () => ({
  FILTROS_INICIALES_CONSOLIDADO: {
    fechaInicio: '2026-11-01',
    fechaFin: '2026-11-30',
    tipo: 'personal',
    servidorId: null,
    unidadId: null,
    regimen: null,
    lugar: 'San Mateo',
  },
  ConsolidadoFiltros: ({ onConsultar }: { onConsultar: () => void }) => (
    <button type="button" onClick={onConsultar}>Consultar</button>
  ),
}))

const BASE: ParamsConsolidado = { fecha_inicio: '2026-11-01', fecha_fin: '2026-11-30', tipo: 'personal' }

function respuesta(sinLugar: number | null): ConsolidadoPermisoResponse {
  return {
    consolidado: [{
      servidor_id: 1,
      servidor_nombre: 'ZETA BETO',
      cedula: '0808888882',
      unidad: 'Dirección Financiera',
      total_permisos: 1,
      total_minutos: 60,
      tiempo_total: '01:00',
      total_dias: 0.13,
    }],
    sin_lugar: sinLugar,
    totales: { total_permisos: 1, total_minutos: 60, tiempo_total: '01:00', total_dias: 0.13 },
    filtros: {
      fecha_inicio: '2026-11-01', fecha_fin: '2026-11-30', tipo: 'personal',
      servidor_id: null, unidad_administrativa_id: null, regimen_laboral: null, lugar_trabajo: 'San Mateo',
    },
  }
}

function renderTab() {
  return render(
    <MantineProvider theme={theme}>
      <ConsolidadoPermisosTab />
    </MantineProvider>,
  )
}

beforeEach(() => {
  estado.datos = undefined
  estado.refetch = vi.fn()
})

describe('textoSinResultados', () => {
  it('en enfermedad habla de ausencias y nombra los reposos', () => {
    const texto = textoSinResultados({ ...BASE, tipo: 'enfermedad' }, null)

    expect(texto.title).toBe('Sin ausencias en el período')
    expect(texto.description).toContain('permisos por enfermedad ni reposos médicos')
  })

  it('con un servidor, habla de él', () => {
    expect(textoSinResultados({ ...BASE, servidor_id: 7 }, null).title)
      .toBe('Este servidor no tiene permisos en el período')
  })

  it('con lugar, dice a cuántos dejó fuera el filtro', () => {
    const lugar = { ...BASE, lugar_trabajo: 'San Mateo' }

    expect(textoSinResultados(lugar, 3).description)
      .toContain('3 servidores con permisos no salen porque su contrato vigente no dice uno de los tres lugares')
    expect(textoSinResultados(lugar, 1).description)
      .toContain('1 servidor con permisos no sale porque')
    // Si no faltó nadie, no lo menciona.
    expect(textoSinResultados(lugar, 0).description).not.toContain('no sale')
  })
})

describe('avisoSinLugar', () => {
  it('concuerda en número y dice ausencias en enfermedad', () => {
    expect(avisoSinLugar(1, 'personal')).toMatch(/^Tiene permisos en el período.*no está en esta lista\.$/)
    expect(avisoSinLugar(4, 'enfermedad')).toMatch(/^Tienen ausencias en el período.*no están en esta lista\.$/)
  })
})

describe('ConsolidadoPermisosTab', () => {
  it('avisa sobre la tabla cuántos deja fuera el lugar', () => {
    estado.datos = respuesta(2)
    renderTab()

    fireEvent.click(screen.getByRole('button', { name: 'Consultar' }))

    expect(screen.getByText('2 servidores sin lugar de trabajo')).toBeTruthy()
  })

  it('sin nadie fuera, no avisa', () => {
    estado.datos = respuesta(null)
    renderTab()

    fireEvent.click(screen.getByRole('button', { name: 'Consultar' }))

    expect(screen.queryByText(/sin lugar de trabajo/)).toBeNull()
  })

  it('consultar otra vez con los mismos filtros vuelve a preguntar', () => {
    estado.datos = respuesta(null)
    renderTab()
    const consultar = screen.getByRole('button', { name: 'Consultar' })

    // La primera la lanza el cambio de clave, no `refetch`.
    fireEvent.click(consultar)
    expect(estado.refetch).not.toHaveBeenCalled()

    fireEvent.click(consultar)
    expect(estado.refetch).toHaveBeenCalledTimes(1)
  })
})
