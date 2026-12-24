import { hoyIso, sumarDias, sumarMeses } from '@/lib/fecha'

/**
 * El mes anterior completo, del primero al último día: lo que se informa a la
 * Contraloría en los diez primeros días de cada mes. El sistema anterior pedía
 * las fechas a mano, y el archivo de enero de 2026 terminó en el 30.
 */
export function mesAnterior(): { desde: string; hasta: string } {
  const primeroDeEste = `${hoyIso().slice(0, 7)}-01`

  return { desde: sumarMeses(primeroDeEste, -1), hasta: sumarDias(primeroDeEste, -1) }
}
