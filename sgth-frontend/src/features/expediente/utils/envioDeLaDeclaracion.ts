import { formatFecha } from '@/lib/fecha'
import type { EnvioDeLaDeclaracion, EstadoDeclaracion } from '@/types/api'

/** En qué va una declaración frente a la Contraloría: sale del archivo que la lleva. */
export function estadoDe(envio: EnvioDeLaDeclaracion | null): EstadoDeclaracion {
  if (!envio) return 'por_informar'
  return envio.subido_en ? 'informada' : 'en_archivo'
}

/** Lo que hay que saber antes de corregir una que ya salió en un archivo. */
export function alCorregirla(envio: EnvioDeLaDeclaracion): string {
  return envio.subido_en
    ? `Se informó a la Contraloría el ${formatFecha(envio.subido_en)}. Corregirla aquí no la corrige allá.`
    : `Va en el archivo generado el ${formatFecha(envio.generado_en)}, que no cambia al corregirla. Si todavía no lo sube, descártelo en «Declaraciones», pestaña «Envíos», y genere otro.`
}

/** Lo mismo, antes de eliminarla. */
export function alEliminarla(envio: EnvioDeLaDeclaracion | null): string {
  if (!envio) return 'No irá en el archivo de la Contraloría, y no se puede deshacer.'

  return envio.subido_en
    ? `Se informó a la Contraloría el ${formatFecha(envio.subido_en)}, y eliminarla aquí no la quita de allá. No se puede deshacer.`
    : `Sigue en el archivo generado el ${formatFecha(envio.generado_en)}: si todavía no lo sube, descártelo y genere otro. No se puede deshacer.`
}
