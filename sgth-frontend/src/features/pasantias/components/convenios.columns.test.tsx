// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { Convenio } from '../services/conveniosService'
import { getColumnasConvenios } from './convenios.columns'

/*
| Los convenios con las instituciones educativas (docs/diseno-pasantias.md,
| 6.8). Revisión del #758 (2026-12-08): uno con terminación futura sale
| «vigente» hasta ese día, y la tabla ofrecía corregirlo o volver a terminarlo,
| que el backend rechaza. Además «desde» se leía como el inicio.
*/

const COLUMNAS = getColumnasConvenios({ onDescargar: () => {}, onEditar: () => {}, onTerminar: () => {} })

function convenio(cambios: Partial<Convenio> = {}): Convenio {
  return {
    id: 3, institucion_educativa_id: 1, institucion: 'Universidad Técnica de Prueba', institucion_siglas: 'UTP',
    numero: 'GADPE-UTP-001', objeto: null, modalidades: [], fecha_suscripcion: null,
    vigente_desde: '2026-01-15', vigente_hasta: null, administrador_servidor_id: null, administrador: null,
    observacion: null, tiene_documento: false, documento_nombre: null,
    situacion: 'vigente', situacion_etiqueta: 'Vigente', rige: true,
    terminado: false, terminado_en: null, motivo_terminacion: null,
    ...cambios,
  }
}

/** Pinta la celda de una columna, como la tabla. */
function celda(accessor: string, c: Convenio) {
  const columna = COLUMNAS.find((col) => col.accessor === accessor)

  return render(<MantineProvider theme={theme} env="test">{columna?.render?.(c, 0)}</MantineProvider>)
}

/** Abre el menú de la fila y dice qué acciones están deshabilitadas. */
async function deshabilitadas(c: Convenio): Promise<string[]> {
  const { unmount } = celda('acciones', c)
  fireEvent.click(screen.getByRole('button', { name: 'Acciones de la fila' }))

  const nombres = ['Corregir convenio', 'Darlo por terminado']
  const items = await Promise.all(nombres.map((n) => screen.findByRole('menuitem', { name: n, hidden: true })))
  const resultado = nombres.filter((_, i) => items[i].hasAttribute('disabled') || items[i].getAttribute('data-disabled') === 'true')
  unmount()

  return resultado
}

const TERMINADO_YA = { terminado: true, terminado_en: '2026-12-01', situacion: 'terminado', situacion_etiqueta: 'Terminado', rige: false } as const
const TERMINA_DESPUES = { terminado: true, terminado_en: '2027-03-31' } as const

describe('las acciones de un convenio', () => {
  it('uno vigente se corrige y se termina', async () => {
    expect(await deshabilitadas(convenio())).toEqual([])
  })

  it('con la terminación puesta, aunque sea futura, ya no se corrige ni se vuelve a terminar', async () => {
    expect(await deshabilitadas(convenio(TERMINADO_YA))).toEqual(['Corregir convenio', 'Darlo por terminado'])
    expect(await deshabilitadas(convenio(TERMINA_DESPUES))).toEqual(['Corregir convenio', 'Darlo por terminado'])
  })

  it('uno vencido se corrige, pero no hace falta terminarlo', async () => {
    const vencido = convenio({ vigente_hasta: '2025-12-31', situacion: 'vencido', situacion_etiqueta: 'Vencido', rige: false })

    expect(await deshabilitadas(vencido)).toEqual(['Darlo por terminado'])
  })
})

describe('la situación de un convenio', () => {
  it('dice desde cuándo terminó, o cuándo termina si la fecha es futura', () => {
    const ya = celda('situacion', convenio(TERMINADO_YA))
    expect(screen.getByText('desde 01/12/2026')).toBeTruthy()
    ya.unmount()

    celda('situacion', convenio(TERMINA_DESPUES))
    expect(screen.getByText('Vigente')).toBeTruthy()
    expect(screen.getByText('termina el 31/03/2027')).toBeTruthy()
  })
})
