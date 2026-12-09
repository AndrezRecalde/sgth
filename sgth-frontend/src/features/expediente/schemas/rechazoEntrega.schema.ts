import { z } from 'zod/v4'

/**
 * El motivo con que Talento Humano rechaza una entrega; el servidor lo ve en
 * el Portal (docs/diseno-actualizacion-documentos-identidad.md, 4.5). Las
 * reglas son las del backend (`DocumentoPorValidarController::rechazar`).
 */
export const rechazoEntregaSchema = z.object({
  motivo: z.string().trim()
    .min(5, 'Explique la razón: al menos 5 caracteres')
    .max(500, 'El motivo no puede pasar de 500 caracteres'),
})

export type RechazoEntregaFormData = z.infer<typeof rechazoEntregaSchema>
