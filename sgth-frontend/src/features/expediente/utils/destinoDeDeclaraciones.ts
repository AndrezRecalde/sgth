import type { EstadoDeclaracion } from '@/types/api'
import { ESTADO_DECLARACION_LABELS } from '../constants/declaraciones'

const PESTANAS = ['registradas', 'por-presentar', 'envios'] as const

/** Con qué abre la pantalla cuando se llega desde el Inicio de Talento Humano. */
export type DestinoDeDeclaraciones = {
  pestana?: (typeof PESTANAS)[number]
  /** El de «Por presentar», `AAAA-MM`. */
  mes?: string
  /** Los filtros de «Registradas». */
  estado?: EstadoDeclaracion
  desde?: string
  hasta?: string
}

export type ParametrosDeDeclaraciones = { [clave in keyof DestinoDeDeclaraciones]?: string }

const siCumple = (valor: string | undefined, forma: RegExp) => (valor && forma.test(valor) ? valor : undefined)
const FECHA = /^\d{4}-(0[1-9]|1[0-2])-\d{2}$/

const esEstado = (valor = ''): valor is EstadoDeclaracion => Object.keys(ESTADO_DECLARACION_LABELS).includes(valor)

/** Lo que dice la dirección. Lo que no se entiende se ignora: la pantalla abre como siempre. */
export function destinoDeDeclaraciones(p: ParametrosDeDeclaraciones): DestinoDeDeclaraciones {
  return {
    pestana: PESTANAS.find((v) => v === p.pestana),
    mes:     siCumple(p.mes, /^\d{4}-(0[1-9]|1[0-2])$/),
    estado:  esEstado(p.estado) ? p.estado : undefined,
    desde:   siCumple(p.desde, FECHA),
    hasta:   siCumple(p.hasta, FECHA),
  }
}
