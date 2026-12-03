import { describe, expect, it } from 'vitest'
import type { MovimientoPersonal } from '@/types/api'
import { faltanParaElVinculo } from './completarVinculoValores'

/*
| El cajón de una acción suscrita avisaba siempre «Se pedirán el número de
| contrato y la remuneración, que aún no están registrados». El nombramiento
| permanente no lleva número (T9) y su R.M.U. sale del puesto, y un borrador
| puede traer los dos: el aviso decía algo que no iba a pasar.
*/

const accion = (m: Partial<MovimientoPersonal>) => m as MovimientoPersonal

describe('faltanParaElVinculo', () => {
  it('el nombramiento permanente con puesto LOSEP no pide nada', () => {
    expect(faltanParaElVinculo(accion({
      tipo_nombramiento_propuesto: 'nombramiento_permanente',
      puesto_destino: { rmu: 1212 } as MovimientoPersonal['puesto_destino'],
    }))).toEqual([])
  })

  it('el obrero sin número ni remuneración pide los dos', () => {
    expect(faltanParaElVinculo(accion({
      tipo_nombramiento_propuesto: 'codigo_trabajo',
    }))).toEqual(['el número de contrato', 'la remuneración'])
  })

  it('el ocasional que ya trae número y remuneración no pide nada', () => {
    expect(faltanParaElVinculo(accion({
      tipo_nombramiento_propuesto: 'servicios_ocasionales',
      numero_contrato: 'CT-2026-0099',
      remuneracion_propuesta: '986.00',
    }))).toEqual([])
  })

  it('el ocasional con R.M.U. del puesto pide solo el número', () => {
    expect(faltanParaElVinculo(accion({
      tipo_nombramiento_propuesto: 'servicios_ocasionales',
      puesto_destino: { rmu: 986 } as MovimientoPersonal['puesto_destino'],
    }))).toEqual(['el número de contrato'])
  })
})
