import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ROUTES } from '@/config/routes'
import type { FilaBandeja, Plazo, TipoPlazo } from '../services/inicioThService'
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

describe('las declaraciones juramentadas por informar', () => {
  const fila = (cambios: Partial<FilaBandeja>): FilaBandeja => ({
    grupo: 'expediente', clave: 'declaraciones_por_informar', total: 12, periodo: '2026-12', desde: '2026-12-02',
    en_archivo: 0, sin_presentar: 0, limite: '2027-01-10', ...cambios,
  })
  const { etiqueta, href, pista } = BANDEJAS.declaraciones_por_informar
  const destino = (f: FilaBandeja) => (typeof href === 'string' ? href : href(f))

  beforeEach(() => { vi.useFakeTimers({ now: new Date(2027, 0, 5) }) })
  afterEach(() => { vi.useRealTimers() })

  it('dice de qué mes son y hasta cuándo, y abre las que cuenta, también las de antes', () => {
    expect(etiqueta(fila({}))).toBe('Declaraciones de diciembre de 2026 por informar')
    expect(pista?.(fila({}))).toBe('Hasta el 10 de enero')
    expect(destino(fila({ desde: '2026-11-03' })))
      .toBe('/sgth/expediente/declaraciones-juramentadas?estado=por_informar&desde=2026-11-03&hasta=2026-12-31')
  })

  it('con el archivo generado lleva a «Envíos», donde se marca como subido', () => {
    const generado = fila({ desde: null, en_archivo: 12 })

    expect(destino(generado)).toBe('/sgth/expediente/declaraciones-juramentadas?pestana=envios')
    expect(pista?.(generado)).toBe('Hasta el 10 de enero · falta subir el archivo o marcarlo como subido')
  })

  it('sin ninguna por informar lleva a quienes no la han presentado', () => {
    const faltan = fila({ total: 0, desde: null, sin_presentar: 3 })

    expect(destino(faltan)).toBe('/sgth/expediente/declaraciones-juramentadas?pestana=por-presentar&mes=2026-12')
    expect(pista?.(faltan)).toBe('Hasta el 10 de enero · faltan 3 por presentar')
    expect(destino(fila({ total: 0, desde: null }))).toBe('/sgth/expediente/declaraciones-juramentadas')
  })

  it('pasado el 10 dice que el plazo terminó', () => {
    vi.setSystemTime(new Date(2027, 0, 11))

    expect(pista?.(fila({ sin_presentar: 1 }))).toBe('El plazo terminó el 10 de enero · falta 1 por presentar')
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
