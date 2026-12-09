import type { SemanticTone } from '@/config/design.tokens'
import type { EstadoPedidoDocumento, TipoCertificadoVotacion } from '@/types/api'

/**
 * La cédula y la papeleta que Talento Humano pide desde el Portal
 * (docs/diseno-actualizacion-documentos-identidad.md, 6).
 */

/** Lo que le falta hacer al servidor, con el tono de lo que significa. */
export const TONO_PEDIDO: Record<EstadoPedidoDocumento, SemanticTone> = {
  pendiente:   'warning',
  por_validar: 'info',
  rechazado:   'danger',
  entregado:   'success',
}

/** Lo que se acepta como papeleta (D5). Espeja `TipoCertificadoVotacion`. */
export const OPCIONES_CERTIFICADO: { value: TipoCertificadoVotacion; label: string }[] = [
  { value: 'votacion', label: 'Certificado de votación' },
  { value: 'exencion', label: 'Certificado de exención' },
  { value: 'multa',    label: 'Comprobante de pago de la multa' },
]

/** La proporción de la cédula: 85,6 × 54 mm, el tamaño de una tarjeta. */
export const PROPORCION_CEDULA = 85.6 / 54

/**
 * El tamaño mínimo de la foto en píxeles del lado largo (regla 12; T7). Es el
 * mismo que exige el backend (`DocumentoDeIdentidad::ladoLargoMinimo`).
 */
export const LADO_LARGO_MINIMO = {
  cedula_identidad:  1000,
  papeleta_votacion: 1200,
} as const

/** Lo que sale de la guía: a lo sumo esto en el lado largo. */
export const LADO_LARGO_MAXIMO = 2000

/** El tope del backend (T4). */
export const PESO_MAXIMO_MB = 10

/** Lo que se le dice al servidor sobre para qué y quién (diseño, 6.2 y 8). */
export const PARA_QUE_SE_PIDEN =
  'Talento Humano usa estos documentos para mantener al día su expediente. Solo los ven usted y Talento Humano.'
