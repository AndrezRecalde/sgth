import { z } from 'zod/v4'
import { noEsFutura } from '@/lib/fecha'

export const envioSubidoSchema = z.object({
  subido_en: z.string()
    .min(1, 'Indique qué día se subió')
    .refine(noEsFutura, 'No puede ser una fecha futura'),
  nota: z.string().trim().max(500),
})

export type EnvioSubidoFormData = z.infer<typeof envioSubidoSchema>
