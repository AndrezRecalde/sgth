import { z } from 'zod/v4'

/**
 * Una institución educativa del catálogo. El nombre repetido lo detiene el
 * backend. Una extranjera, como la UNIR, lleva su país en lugar de la
 * provincia y el cantón.
 */
export const institucionSchema = z
  .object({
    nombre: z.string().trim().min(3).max(200),
    siglas: z.string().trim().max(30).nullish(),
    tipo: z.enum(['universidad', 'escuela_politecnica', 'instituto_superior', 'colegio'], {
      message: 'Elija el tipo de institución',
    }),
    // Solo decide qué campos se muestran: se envía el país.
    extranjera: z.boolean(),
    pais: z.string().trim().max(100).nullish(),
    // Solo para elegir el cantón: no se envía.
    provincia_id: z.number().nullish(),
    canton_id: z.number().nullish(),
    activa: z.boolean(),
  })
  .superRefine((v, ctx) => {
    if (!v.extranjera) return
    const pais = v.pais?.trim() ?? ''
    if (pais.length < 3) {
      ctx.addIssue({ code: 'custom', path: ['pais'], message: 'Escriba el país de la institución' })
    } else if (pais.toLowerCase() === 'ecuador') {
      ctx.addIssue({ code: 'custom', path: ['pais'], message: 'Una institución de Ecuador no es extranjera' })
    }
  })

export type InstitucionFormData = z.infer<typeof institucionSchema>
