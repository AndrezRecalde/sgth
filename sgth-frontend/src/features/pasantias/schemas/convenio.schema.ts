import { z } from 'zod/v4'

/**
 * Un convenio con una institución educativa. El número repetido dentro de la
 * misma institución lo detiene el backend.
 */
export const convenioSchema = z
  .object({
    institucion_educativa_id: z.number({ message: 'Elija la institución educativa' }),
    numero: z.string().trim().min(1, 'Escriba el número del convenio').max(100),
    objeto: z.string().max(2000).nullish(),
    modalidades: z
      .array(z.enum(['pasantia', 'practica_laboral', 'servicio_comunitario', 'practica_bachillerato']))
      .min(1, 'Marque al menos una modalidad que cubra el convenio'),
    fecha_suscripcion: z.string().nullish(),
    vigente_desde: z.string({ message: 'Elija desde cuándo rige' }).min(1, 'Elija desde cuándo rige'),
    vigente_hasta: z.string().nullish(),
    administrador_servidor_id: z.number().nullish(),
    observacion: z.string().max(1000).nullish(),
    archivo: z.instanceof(File).nullish(),
  })
  .refine((v) => !v.vigente_hasta || !v.vigente_desde || v.vigente_hasta >= v.vigente_desde, {
    message: 'No puede terminar antes de empezar',
    path: ['vigente_hasta'],
  })

export type ConvenioFormData = z.infer<typeof convenioSchema>

/** Darlo por terminado antes de su fin. */
export const terminarConvenioSchema = z.object({
  terminado_en: z.string({ message: 'Elija la fecha' }).min(1, 'Elija la fecha'),
  motivo: z.string().trim().min(5, 'Explique el motivo en unas palabras').max(1000),
})

export type TerminarConvenioFormData = z.infer<typeof terminarConvenioSchema>
