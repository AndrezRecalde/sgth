import type { DefaultValues } from 'react-hook-form'
import type { DeclaracionJuramentada, DeclaracionPorPresentar } from '@/types/api'
import type { DeclaracionFormData } from '../schemas/declaracion.schema'

interface Origen {
  servidorId?: number
  /** La que se corrige. */
  declaracion?: DeclaracionJuramentada | null
  /** La fila de «Por presentar» desde la que se registra. */
  falta?: DeclaracionPorPresentar | null
}

/** Con qué empieza el formulario de una declaración. */
export function valoresDeLaDeclaracion({ servidorId, declaracion: d, falta }: Origen): DefaultValues<DeclaracionFormData> {
  const servidor = d?.servidor_id ?? falta?.servidor.id ?? servidorId

  return {
    ...(servidor === undefined ? {} : { servidor_id: servidor }),
    tipo_declaracion:  d?.tipo_declaracion ?? falta?.tipo_declaracion ?? 'inicio_gestion',
    fecha_declaracion: d?.fecha_declaracion?.split('T')[0] ?? '',
    codigo_barras:     d?.codigo_barras ?? '',
    // El inicio y el fin son de ese vínculo, aunque se presenten tarde y la
    // regla por la fecha proponga otro. La periódica va con el vigente.
    contrato_id:       d?.contrato_id ?? (falta && falta.tipo_declaracion !== 'periodica' ? falta.contrato_id : null),
    persona_expuesta:  d?.persona_expuesta == null ? null : d.persona_expuesta ? 'si' : 'no',
    documento:         null,
  }
}
