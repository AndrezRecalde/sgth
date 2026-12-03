/**
 * Cómo se escriben los cumpleaños en el Portal.
 */

/**
 * El día y el mes, sin el año: «2 de diciembre». Se lee en UTC para que la
 * fecha `AAAA-MM-DD` no salga como el día anterior en Ecuador (UTC-5).
 */
export function diaYMes(fecha: string): string {
  const dt = new Date(`${fecha}T00:00:00Z`)
  if (isNaN(dt.getTime())) return ''
  return dt.toLocaleDateString('es-EC', { timeZone: 'UTC', day: 'numeric', month: 'long' })
}

/**
 * Un nombre en mayúsculas sostenidas («ANA MARÍA») pasa a «Ana María»: en una
 * felicitación no se grita. Si ya trae minúsculas se respeta como está
 * («María de los Ángeles», «McKenzie»).
 */
export function nombrePropio(nombre: string): string {
  const limpio = nombre.trim().replace(/\s+/g, ' ')
  if (limpio !== limpio.toLocaleUpperCase('es')) return limpio

  return limpio
    .toLocaleLowerCase('es')
    .replace(/(^|[\s'-])(\p{L})/gu, (_, antes: string, letra: string) => antes + letra.toLocaleUpperCase('es'))
}
