import { z } from 'zod/v4'
import { hoyIso } from '@/lib/fecha'
import type { MedidaCaptura } from '../services/misDocumentosIdentidadService'

/** Lo que deja la guía de captura: la foto recortada, o el PDF tal cual. */
export interface FotoCapturada {
  archivo: File
  /** Para la vista previa; null en un PDF. */
  url:     string | null
  esPdf:   boolean
  medida:  MedidaCaptura | null
}

const foto = z.custom<FotoCapturada>((v) => typeof v === 'object' && v !== null && 'archivo' in v)

/**
 * La cédula o la papeleta que el servidor entrega
 * (docs/diseno-actualizacion-documentos-identidad.md, 4.5 y 6.3). Las reglas
 * son las de `EntregarDocumentoIdentidadRequest`; si hay un pedido abierto lo
 * dice el backend.
 */
export const entregaDocumentoSchema = z.object({
  tipo_documento:    z.enum(['cedula_identidad', 'papeleta_votacion']),
  archivo:           foto.nullable(),
  reverso:           foto.nullable(),
  fecha_vencimiento: z.string(),
  tipo_certificado:  z.string(),
  numero_documento:  z.string().trim().max(20, 'Máximo 20 caracteres'),
  confirmo:          z.boolean(),
}).superRefine((v, ctx) => {
  const falta = (path: string, message: string) => ctx.addIssue({ code: 'custom', path: [path], message })
  const esCedula = v.tipo_documento === 'cedula_identidad'

  if (!v.archivo) falta('archivo', esCedula ? 'Tome la foto del frente o elija el PDF con las dos caras' : 'Tome la foto o elija el archivo')

  if (esCedula) {
    if (v.archivo && !v.archivo.esPdf && !v.reverso) falta('reverso', 'Falta la foto del reverso de la cédula')
    if (!v.fecha_vencimiento) falta('fecha_vencimiento', 'Indique la fecha de caducidad que trae su cédula')
    else if (v.fecha_vencimiento < hoyIso()) falta('fecha_vencimiento', 'La cédula ya caducó: renuévela en el Registro Civil y suba la nueva')
  } else if (!v.tipo_certificado) {
    falta('tipo_certificado', 'Indique qué presenta')
  }

  if (!v.confirmo) falta('confirmo', 'Revise las fotos y confirme que se leen')
})

export type EntregaDocumentoFormData = z.infer<typeof entregaDocumentoSchema>
