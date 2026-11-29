import { describe, expect, it } from 'vitest'
import { esDignidad } from './clasificacionPuesto'

/*
| A la Prefectura y a la Viceprefectura no se llega por acción de personal: su
| período empieza con la credencial del CNE o con la resolución del Consejo, y
| eso se registra en «Autoridades electas», que tiene su propio selector.
|
| El selector de puesto las ofrecía igual y dejaba llenar el formulario entero;
| el rechazo llegaba al enviar. En este mismo módulo la norma es la contraria:
| esconder lo que no aplica (hallazgo N3).
|
| Una dignidad se reconoce por el rol del puesto o, si no lo tiene, por el de
| su grado, que es donde el dato existe seguro.
*/

describe('esDignidad', () => {
  it('la reconoce por el rol del puesto', () => {
    expect(esDignidad({ rol_puesto: 'dignatario' })).toBe(true)
  })

  it('y por el del grado, cuando el puesto no lo lleva', () => {
    expect(esDignidad({ rol_puesto: null, grupo_ocupacional: { rol_puesto: 'dignatario' } })).toBe(true)
  })

  it('un puesto ordinario no lo es', () => {
    expect(esDignidad({ rol_puesto: 'ejecucion_procesos' })).toBe(false)
    expect(esDignidad({ rol_puesto: 'direccion_unidad', grupo_ocupacional: { rol_puesto: 'direccion_unidad' } })).toBe(false)
  })

  it('sin datos no lo es: un hueco no convierte un puesto en dignidad', () => {
    expect(esDignidad(null)).toBe(false)
    expect(esDignidad(undefined)).toBe(false)
    expect(esDignidad({})).toBe(false)
    expect(esDignidad({ rol_puesto: null, grupo_ocupacional: null })).toBe(false)
  })
})
