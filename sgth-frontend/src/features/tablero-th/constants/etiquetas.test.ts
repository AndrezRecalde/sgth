import { describe, expect, it } from 'vitest'
import { ROUTES } from '@/config/routes'
import type { Plazo, TipoPlazo } from '../services/inicioThService'
import { BANDEJAS, hrefDelPlazo, hrefDelTipoDePlazo } from './etiquetas'

/*
| A dónde lleva cada cifra del Inicio de Talento Humano
| (docs/diseno-inicio-talento-humano.md, PR 3): al listado con el filtro que
| enseña lo que la cifra cuenta, para no tener que filtrarlo a mano.
*/

const plazo = (tipo: TipoPlazo, servidor: Plazo['servidor'] = null): Plazo => ({
  tipo, fecha: '2026-12-31', dias_restantes: 15, servidor, unidad: null, detalle: null, referencia_id: 7,
})

describe('los enlaces de «Por atender»', () => {
  it('abren la pestaña, la sección o el estado que la fila cuenta', () => {
    expect(BANDEJAS.certificados_por_aprobar.href).toBe('/sgth/asistencia/permisos?pestana=certificados')
    expect(BANDEJAS.solicitudes_de_accion.href).toBe('/sgth/expediente/acciones-personal?seccion=solicitudes')
    expect(BANDEJAS.acciones_por_registrar.href).toBe('/sgth/expediente/acciones-personal?estado=suscrita')
    expect(BANDEJAS.acciones_por_notificar.href).toBe('/sgth/expediente/acciones-personal?estado=registrada')
  })

  it('van sin filtro a los listados que ya abren en lo que la fila cuenta', () => {
    expect(BANDEJAS.permisos_por_confirmar.href).toBe(ROUTES.SGTH.ASISTENCIA_PERMISOS)
    expect(BANDEJAS.vacaciones_por_registrar.href).toBe(ROUTES.SGTH.ASISTENCIA_VACACIONES)
    expect(BANDEJAS.licencias_por_aprobar.href).toBe(ROUTES.SGTH.ASISTENCIA_LICENCIAS)
    expect(BANDEJAS.acciones_por_suscribir.href).toBe(ROUTES.SGTH.ACCIONES_PERSONAL)
  })
})

describe('el calendario de feriados', () => {
  it('dice de qué año es y lleva a su pantalla, con la pista solo si falta', () => {
    const fila = { grupo: 'asistencia', clave: 'calendario_por_confirmar', total: 1, anio: 2027 } as const

    expect(BANDEJAS.calendario_por_confirmar.etiqueta(fila)).toBe('Calendario de feriados de 2027 por confirmar')
    expect(BANDEJAS.calendario_por_confirmar.href).toBe('/sgth/asistencia/feriados')
    expect(BANDEJAS.calendario_por_confirmar.pista?.(fila)).toBe('Compárelo con el cronograma oficial')
    expect(BANDEJAS.calendario_por_confirmar.pista?.({ ...fila, total: 0 })).toBeNull()
  })
})

describe('los enlaces de «Próximos plazos»', () => {
  it('una fila que junta varios lleva al listado de su tipo, filtrado', () => {
    expect(hrefDelTipoDePlazo('contrato')).toBe('/sgth/expediente?situacion=contrato_por_terminar')
    expect(hrefDelTipoDePlazo('periodo_de_prueba')).toBe('/sgth/expediente/acciones-personal?seccion=prueba')
    expect(hrefDelTipoDePlazo('reintegro')).toBe('/sgth/expediente/acciones-personal?seccion=ausencias')
    expect(hrefDelTipoDePlazo('subrogacion')).toBe('/sgth/expediente/subrogaciones?vence=30')
    expect(hrefDelTipoDePlazo('convenio_de_pasantia')).toBe(ROUTES.SGTH.PASANTIAS_CONVENIOS)
    expect(hrefDelTipoDePlazo('sumario')).toBe(ROUTES.SGTH.DISCIPLINARIO)
  })

  it('un plazo del vínculo de una persona lleva a su expediente', () => {
    const ana = { id: 42, nombre: 'Ana Pérez' }

    expect(hrefDelPlazo(plazo('contrato', ana))).toBe(ROUTES.SGTH.EXPEDIENTE_SERVIDOR(42))
    expect(hrefDelPlazo(plazo('periodo_de_prueba', ana))).toBe(ROUTES.SGTH.EXPEDIENTE_SERVIDOR(42))
    expect(hrefDelPlazo(plazo('reintegro', ana))).toBe(ROUTES.SGTH.EXPEDIENTE_SERVIDOR(42))
  })

  it('una subrogación sola lleva al listado de las que terminan, no al expediente', () => {
    expect(hrefDelPlazo(plazo('subrogacion', { id: 42, nombre: 'Ana Pérez' })))
      .toBe('/sgth/expediente/subrogaciones?vence=30')
  })

  it('un plazo sin persona —el de un sumario— lleva al listado de su tipo', () => {
    expect(hrefDelPlazo(plazo('sumario'))).toBe(ROUTES.SGTH.DISCIPLINARIO)
    expect(hrefDelPlazo(plazo('contrato'))).toBe('/sgth/expediente?situacion=contrato_por_terminar')
  })
})
