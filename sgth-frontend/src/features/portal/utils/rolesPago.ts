/**
 * El mes de un rol, para leer: «octubre de 2026». Sale del primer día del
 * período (`AAAA-MM-DD`), en UTC para que no dependa del reloj de quien mira.
 */
export function mesDelRol(periodoDesde: string): string {
  const fecha = new Date(`${periodoDesde}T00:00:00Z`)
  if (isNaN(fecha.getTime())) return '—'

  return fecha.toLocaleDateString('es-EC', { timeZone: 'UTC', month: 'long', year: 'numeric' })
}

/** El mismo mes con mayúscula inicial, para un título: «Octubre de 2026». */
export function mesDelRolTitulo(periodoDesde: string): string {
  const mes = mesDelRol(periodoDesde)

  return mes.charAt(0).toUpperCase() + mes.slice(1)
}
