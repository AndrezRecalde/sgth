import { isValidElement } from 'react'
import { describe, expect, it, vi } from 'vitest'
import type { TableAction } from '@/components/ui'
import type { SolicitudCargaFamiliar } from '@/types/api'
import { getCargasPorValidarColumns } from './cargasPorValidar.columns'

/*
| Trabajo Social valida en «Cargas por validar» pero no abre el expediente
| (2026-12-16): su acción lleva a «Familia y condición». Talento Humano sigue
| abriendo el expediente.
*/

const solicitud = { id: 1, tiene_documento: false } as SolicitudCargaFamiliar

function etiquetasDeAcciones(abreExpediente: boolean): string[] {
  const columnas = getCargasPorValidarColumns({
    onDocumento: vi.fn(),
    onValidar: vi.fn(),
    onRechazar: vi.fn(),
    onExpediente: vi.fn(),
    abreExpediente,
  })
  const acciones = columnas.find((c) => c.accessor === 'acciones')
  const celda = acciones?.render?.(solicitud, 0)
  if (!isValidElement<{ actions: TableAction[] }>(celda)) throw new Error('La columna de acciones no pinta TableActions')

  return celda.props.actions.filter((a) => !a.hidden).map((a) => a.label)
}

describe('la acción de abrir en «Cargas por validar»', () => {
  it('a quien abre el expediente lo lleva al expediente', () => {
    const etiquetas = etiquetasDeAcciones(true)
    expect(etiquetas).toContain('Abrir expediente')
    expect(etiquetas).not.toContain('Abrir familia y condición')
  })

  it('a Trabajo Social, a «Familia y condición»', () => {
    const etiquetas = etiquetasDeAcciones(false)
    expect(etiquetas).toContain('Abrir familia y condición')
    expect(etiquetas).not.toContain('Abrir expediente')
  })
})
