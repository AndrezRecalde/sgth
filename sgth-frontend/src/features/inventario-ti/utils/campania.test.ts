import { describe, expect, it } from 'vitest'
import type { Campania } from '../services/campaniasService'
import { quienHaceCampania } from './campania'

/*
| Quién hace la campaña, como se ve en el plan preventivo: desde el 2026-12-12
| una campaña lleva uno o varios técnicos.
*/

function campania(datos: Partial<Campania>): Campania {
  return {
    id: 1, nombre: 'Preventivo piso 3', descripcion: 'Limpieza interna', situacion: 'en_curso', realizado_por: 'tic',
    contrato_id: null, contrato: null, proveedor: null, contrato_fin: null,
    ubicacion_id: 1, ubicacion: 'Edificio Central · Piso 3', unidad_id: null, unidad: null,
    tecnicos: [], fecha_inicio: '2026-10-12', fecha_fin: '2026-10-23',
    cerrada_por: null, cerrada_en: null, total: null, hechos: null, omitidos: null,
    ...datos,
  }
}

const ana = { id: 7, nombre: 'Ana Quiñónez' }
const luis = { id: 9, nombre: 'Luis Cortez' }

describe('quienHaceCampania', () => {
  it('la de TIC nombra a sus técnicos, en el orden en que se eligieron', () => {
    expect(quienHaceCampania(campania({ tecnicos: [ana] }))).toEqual({ principal: 'Ana Quiñónez', detalle: null })
    expect(quienHaceCampania(campania({ tecnicos: [luis, ana] })).principal).toBe('Luis Cortez, Ana Quiñónez')
  })

  it('la del proveedor va a su nombre; los técnicos de TIC acompañan', () => {
    const delProveedor = { realizado_por: 'proveedor' as const, contrato: 'SIE-018', proveedor: 'Compusoft S.A.' }

    expect(quienHaceCampania(campania(delProveedor))).toEqual({ principal: 'Compusoft S.A.', detalle: 'Contrato SIE-018' })
    expect(quienHaceCampania(campania({ ...delProveedor, tecnicos: [ana] })).detalle).toBe('Contrato SIE-018 · acompaña Ana Quiñónez')
    expect(quienHaceCampania(campania({ ...delProveedor, tecnicos: [ana, luis] })).detalle)
      .toBe('Contrato SIE-018 · acompañan Ana Quiñónez, Luis Cortez')
  })
})
