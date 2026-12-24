import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cambiarDescansoSchema, diaNoLaborableSchema, type DiaNoLaborableFormData } from './feriado.schema'

/*
| Lo que exige el formulario «Registrar día no laborable»
| (docs/diseno-feriados.md, 4.2). La norma es obligatoria en la suspensión y en
| el día que ya pasó; de ahí sale también su asterisco.
*/

const local: DiaNoLaborableFormData = {
  tipo: 'local', nombre: 'Cantonización', fecha: '2027-07-15', descanso: '2027-07-16', se_repite: false, norma: '',
}

const conError = (cambios: Partial<DiaNoLaborableFormData>) => {
  const r = diaNoLaborableSchema.safeParse({ ...local, ...cambios })
  return r.success ? [] : r.error.issues.map((i) => i.path.join('.'))
}

describe('registrar un día no laborable', () => {
  beforeEach(() => { vi.useFakeTimers({ now: new Date(2027, 5, 15, 10) }) })
  afterEach(() => { vi.useRealTimers() })

  it('el feriado local que viene no necesita norma', () => {
    expect(conError({})).toEqual([])
  })

  it('el local pide el día en que se descansa; la suspensión, no', () => {
    expect(conError({ descanso: '' })).toEqual(['descanso'])
    expect(conError({ tipo: 'suspension', descanso: '', norma: 'Decreto 600' })).toEqual([])
  })

  it('la suspensión y el día que ya pasó piden la norma', () => {
    expect(conError({ tipo: 'suspension' })).toEqual(['norma'])
    expect(conError({ fecha: '2027-06-10', descanso: '2027-06-11' })).toEqual(['norma'])
    expect(conError({ fecha: '2027-06-10', descanso: '2027-06-11', norma: 'Ordenanza 9' })).toEqual([])
    // Unos espacios no son una norma.
    expect(conError({ tipo: 'suspension', norma: '   ' })).toEqual(['norma'])
  })

  it('con el formulario vacío salen todos a la vez', () => {
    expect(conError({ nombre: '', fecha: '', descanso: '' }).sort()).toEqual(['descanso', 'fecha', 'nombre'])
  })
})

it('cambiar el descanso siempre pide la norma', () => {
  expect(cambiarDescansoSchema.safeParse({ descanso: '2027-08-10', norma: '' }).success).toBe(false)
  expect(cambiarDescansoSchema.safeParse({ descanso: '2027-08-10', norma: 'Decreto 700' }).success).toBe(true)
})
