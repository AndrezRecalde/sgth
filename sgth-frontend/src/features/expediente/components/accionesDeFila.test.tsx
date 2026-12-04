import { describe, expect, it } from 'vitest'
import type { ReactElement } from 'react'
import type { TableAction } from '@/components/ui/TableActions'
import type { SolicitudAccion } from '@/features/portal/services/misSolicitudesService'
import type { AusenciaTemporal } from '../services/ausenciaTemporalService'
import type { PeriodoDePrueba } from '../services/periodoDePruebaService'
import { accionesDeLaSolicitud } from './solicitudesDelPortal.columns'
import { getAusenciaColumns } from './ausenciasTemporales.columns'
import { getPeriodoDePruebaColumns } from './periodosDePrueba.columns'

/*
| Regla 06: lo que no se puede hacer por permisos se esconde (`hidden`); lo que
| no se puede por el estado del registro se deshabilita (`disabled`). En las
| pestañas de Acciones de Personal se escondía también por estado, y la única
| acción de una fila desaparecía con el menú entero, sin decir por qué
| (revisión de diseño de Acciones de Personal, 2026-12-02).
*/

const nada = () => {}
const accion = (acciones: TableAction[], label: string) => acciones.find((a) => a.label === label)!
const delMenu = (elemento: unknown) => (elemento as ReactElement<{ actions: TableAction[] }>).props.actions

describe('Solicitudes del portal', () => {
  const solicitud = (s: Partial<SolicitudAccion>) => ({ servidor: { id: 5 }, estado: 'pendiente', ...s }) as SolicitudAccion
  const acciones = (s: Partial<SolicitudAccion>, puedePreparar: (servidorId?: number | null) => boolean = () => true) =>
    accionesDeLaSolicitud(solicitud(s), { puedePreparar, onVerRespaldo: nada, onPreparar: nada, onRechazar: nada })

  it('una atendida enseña «Preparar» y «Rechazar» deshabilitadas, no las esconde', () => {
    const a = acciones({ estado: 'atendida' })

    expect(accion(a, 'Preparar la acción')).toMatchObject({ disabled: true, hidden: false })
    expect(accion(a, 'Rechazar')).toMatchObject({ disabled: true, hidden: false })
  })

  it('la que se tiene por aceptada no se rechaza, pero se prepara', () => {
    const a = acciones({ aceptada_por_el_plazo: true })

    expect(accion(a, 'Rechazar').disabled).toBe(true)
    expect(accion(a, 'Preparar la acción').disabled).toBe(false)
  })

  it('la solicitud propia de quien mira no ofrece tramitarla (TH 24)', () => {
    const a = acciones({}, (servidorId) => servidorId !== 5)

    expect(accion(a, 'Preparar la acción').hidden).toBe(true)
    expect(accion(a, 'Rechazar').hidden).toBe(true)
    expect(accion(a, 'Ver el respaldo').hidden).toBeUndefined()
  })
})

describe('Ausencias y reemplazos', () => {
  it('con el reintegro ya preparado, «Reintegrar» se deshabilita y el menú sigue', () => {
    const columna = getAusenciaColumns({ puedePreparar: () => true, onReintegrar: nada }).at(-1)!
    const a = delMenu(columna.render!({ servidor: { id: 1 }, reintegro: { id: 3 } } as Partial<AusenciaTemporal> as AusenciaTemporal, 0))

    expect(accion(a, 'Reintegrar')).toMatchObject({ disabled: true, hidden: false })
  })
})

describe('Períodos de prueba', () => {
  const menu = (p: Partial<PeriodoDePrueba>) => {
    const columna = getPeriodoDePruebaColumns({ puedePreparar: () => true, onPrepararDefinitivo: nada, onReintegrar: nada }).at(-1)!

    return delMenu(columna.render!({ servidor: { id: 1 }, definitivo: null, reintegro: null, ...p } as PeriodoDePrueba, 0))
  }

  it('en curso, el definitivo se deshabilita en vez de esconderse', () => {
    expect(accion(menu({ concluida: false, motivo: 'de_prueba' }), 'Preparar nombramiento definitivo'))
      .toMatchObject({ disabled: true, hidden: false })
  })

  it('el reintegro solo existe en el ascenso: en el ingreso no se ofrece', () => {
    expect(accion(menu({ concluida: true, motivo: 'de_prueba' }), 'Reintegrar al puesto anterior').hidden).toBe(true)
  })
})
