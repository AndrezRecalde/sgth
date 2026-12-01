/**
 * El mes de un rol, para leer: «octubre de 2026». Sale del primer día del
 * período (`AAAA-MM-DD`), en UTC para que no dependa del reloj de quien mira.
 */
export function mesDelRol(periodoDesde: string): string {
  const fecha = new Date(`${periodoDesde}T00:00:00Z`)
  if (isNaN(fecha.getTime())) return '—'

  return fecha.toLocaleDateString('es-EC', { timeZone: 'UTC', month: 'long', year: 'numeric' })
}
