import type { Constatacion } from '../services/constatacionesService'

/**
 * Qué se constata, en palabras, como en el acta: «Gestión Administrativa y
 * Gestión de TIC, con sus subunidades», o «Todas las unidades» si se recorre
 * el piso entero. Antes, sin unidad no se decía nada y no se veía que era
 * todo el piso (2026-12-17).
 */
export function unidadesDeConstatacion(c: Pick<Constatacion, 'unidades'>): string {
  const nombres = c.unidades.map((u) => u.nombre ?? '').filter(Boolean)
  if (nombres.length === 0) return 'Todas las unidades'

  const lista = nombres.length === 1 ? nombres[0] : `${nombres.slice(0, -1).join(', ')} y ${nombres.at(-1)}`
  return `${lista}, con sus subunidades`
}
