import { describe, expect, it } from 'vitest'
import type { PuestoConRelaciones, ServidorBusqueda } from '@/types/api'
import { porQueNoCubre, porQueNoSeEncarga } from './subrogaciones'

/*
| El encargo aceptaba cualquier puesto vacante, y quien cubría no se miraba: en
| la tercera prueba de Acciones de Personal (hallazgo T1) se encargó un puesto
| de obreros. Talento Humano confirmó que el encargo es solo de jefaturas. Las
| dos funciones espejan las reglas de `SubrogacionService` para avisar antes de
| guardar.
*/

const puesto = (atributos: Partial<PuestoConRelaciones>) =>
  ({ id: 1, ...atributos }) as PuestoConRelaciones

const servidor = (contrato: ServidorBusqueda['contrato_vigente']) =>
  ({ id: 1, nombre: 'Ana', apellido: 'Pérez', contrato_vigente: contrato }) as ServidorBusqueda

describe('porQueNoSeEncarga', () => {
  it('una jefatura LOSEP se encarga', () => {
    expect(porQueNoSeEncarga(puesto({ es_jefe: true, regimen_laboral: 'losep' }))).toBeNull()
  })

  it('un puesto que no es de jefatura, no', () => {
    expect(porQueNoSeEncarga(puesto({ es_jefe: false, regimen_laboral: 'losep' }))).toBe('jefatura')
  })

  it('uno de obreros tampoco, aunque sea de jefatura: lo dice el régimen', () => {
    expect(porQueNoSeEncarga(puesto({ es_jefe: true, regimen_laboral: 'codigo_trabajo' }))).toBe('regimen')
  })

  it('sin puesto elegido no hay nada que decir', () => {
    expect(porQueNoSeEncarga(null)).toBeNull()
  })
})

describe('porQueNoCubre', () => {
  it('un servidor LOSEP en funciones cubre', () => {
    expect(porQueNoCubre(servidor({ tipo_nombramiento: 'nombramiento_permanente', remuneracion: '1200.00', supuesto_provisional: null })))
      .toBeNull()
  })

  it('sin vínculo vigente, no', () => {
    expect(porQueNoCubre(servidor(null))).toBe('sin_vinculo')
  })

  it('un obrero o un profesional, tampoco', () => {
    expect(porQueNoCubre(servidor({ tipo_nombramiento: 'codigo_trabajo', remuneracion: null, supuesto_provisional: null }))).toBe('regimen')
    expect(porQueNoCubre(servidor({ tipo_nombramiento: 'servicios_profesionales', remuneracion: null, supuesto_provisional: null })))
      .toBe('regimen')
  })

  it('si el buscador no mandó el vínculo, decide el backend', () => {
    expect(porQueNoCubre({ id: 1, nombre: 'Ana', apellido: 'Pérez' } as ServidorBusqueda)).toBeNull()
  })
})
