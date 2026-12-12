import { plural } from '@/lib/plural'
import { OTROS_TIPOS, TIPOS_ACTIVIDAD } from '../constants/actividades'
import type { TipoActividadSoporte } from '../services/actividadesSoporteService'

/**
 * La tarjeta «Préstamos, consumibles y más»: cuántas actividades suma y su
 * desglose, en singular cuando hay una («1 consumible entregado · 2
 * constataciones»). Los tipos sin actividades no se nombran.
 */
export function otrasActividades(resumen?: Record<TipoActividadSoporte, number>): { total: number; desglose: string } {
  const cantidad = (tipo: TipoActividadSoporte) => resumen?.[tipo] ?? 0

  return {
    total: OTROS_TIPOS.reduce((n, tipo) => n + cantidad(tipo), 0),
    desglose: TIPOS_ACTIVIDAD
      .filter((t) => OTROS_TIPOS.includes(t.tipo) && cantidad(t.tipo) > 0)
      .map((t) => plural(cantidad(t.tipo), t.singular.toLowerCase(), t.etiqueta.toLowerCase()))
      .join(' · '),
  }
}
