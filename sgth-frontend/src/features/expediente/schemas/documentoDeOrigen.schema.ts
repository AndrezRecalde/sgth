import { z } from 'zod/v4'

/**
 * El documento de origen de un acto de autoridad, al suscribirlo (fase 4.1b):
 * lo exige `MovimientoPersonalStateService::exigirDocumentoDeOrigen()`. Vivía
 * dentro del modal; la regla 07 pone el esquema en su archivo.
 */
export const documentoDeOrigenSchema = z.object({
  resolucion_numero: z
    .string()
    .trim()
    .min(1, 'Indique el documento con el que se archiva este acto')
    .max(100, 'El número no puede exceder los 100 caracteres'),
})

export type DocumentoDeOrigenFormData = z.infer<typeof documentoDeOrigenSchema>
