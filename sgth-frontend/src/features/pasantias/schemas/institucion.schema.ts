import { z } from 'zod/v4'

/** Una institución educativa del catálogo. El nombre repetido lo detiene el backend. */
export const institucionSchema = z.object({
  nombre: z.string().trim().min(3).max(200),
  siglas: z.string().trim().max(30).nullish(),
  tipo: z.enum(['universidad', 'escuela_politecnica', 'instituto_superior', 'colegio'], {
    message: 'Elija el tipo de institución',
  }),
  // Solo para elegir el cantón: no se envía.
  provincia_id: z.number().nullish(),
  canton_id: z.number().nullish(),
  activa: z.boolean(),
})

export type InstitucionFormData = z.infer<typeof institucionSchema>
