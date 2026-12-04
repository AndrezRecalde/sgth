import { z } from 'zod/v4'

/**
 * La referencia del dictamen presupuestario que se pide al suscribir una
 * acción con efecto económico (LOSEP, Art. 105). Vivía dentro del modal; la
 * regla 07 pone el esquema en su archivo.
 */
export const dictamenPresupuestarioSchema = z.object({
  referencia: z
    .string()
    .trim()
    .min(3, 'Escriba la referencia del dictamen — es el respaldo del compromiso')
    .max(255, 'No puede exceder los 255 caracteres'),
})

export type DictamenPresupuestarioFormData = z.infer<typeof dictamenPresupuestarioSchema>
