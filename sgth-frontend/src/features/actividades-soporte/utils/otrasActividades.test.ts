import { describe, expect, it } from 'vitest'
import type { TipoActividadSoporte } from '../services/actividadesSoporteService'
import { otrasActividades } from './otrasActividades'

const resumen = (cambios: Partial<Record<TipoActividadSoporte, number>>): Record<TipoActividadSoporte, number> => ({
  ticket: 0, actividad: 0, mantenimiento: 0, entrega: 0, recepcion: 0, consumible: 0, baja: 0, constatacion: 0,
  escalamiento: 0, gestion_proveedor: 0, ...cambios,
})

describe('otrasActividades', () => {
  it('nombra en singular lo que hay una vez y en plural lo que hay varias', () => {
    expect(otrasActividades(resumen({ consumible: 1, constatacion: 1 })))
      .toEqual({ total: 2, desglose: '1 consumible entregado · 1 constatación' })
    expect(otrasActividades(resumen({ entrega: 2, baja: 1, constatacion: 3 })))
      .toEqual({ total: 6, desglose: '2 préstamos entregados · 1 baja propuesta · 3 constataciones' })
  })

  it('suma lo que fue al proveedor', () => {
    expect(otrasActividades(resumen({ escalamiento: 2, gestion_proveedor: 1 })))
      .toEqual({ total: 3, desglose: '2 escalados al proveedor · 1 gestionado con el proveedor' })
  })

  it('no cuenta tickets, actividades relevantes ni mantenimientos, ni nombra lo que está en cero', () => {
    expect(otrasActividades(resumen({ ticket: 4, actividad: 3, mantenimiento: 2, recepcion: 1 })))
      .toEqual({ total: 1, desglose: '1 préstamo recibido' })
  })

  it('sin informe todavía, cero y sin desglose', () => {
    expect(otrasActividades(undefined)).toEqual({ total: 0, desglose: '' })
  })
})
