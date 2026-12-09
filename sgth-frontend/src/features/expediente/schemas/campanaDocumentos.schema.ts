import { z } from 'zod/v4'
import { fromDateValue } from '@/lib/fecha'

/**
 * Una campaña de documentos (docs/diseno-actualizacion-documentos-identidad.md,
 * 4.2 y 7.2). Las reglas son las de `GuardarCampanaDocumentosRequest`; que no
 * se cruce con otra campaña (T2) y qué se puede cambiar de una abierta lo dice
 * el backend.
 */
export const campanaDocumentosSchema = z.object({
  nombre: z.string().trim().min(1, 'Ponga un nombre a la campaña').max(150, 'Máximo 150 caracteres'),
  instrucciones: z.string().max(2000, 'Máximo 2000 caracteres'),
  tipos_documento: z.array(z.enum(['cedula_identidad', 'papeleta_votacion']))
    .min(1, 'Elija al menos un documento: la cédula, la papeleta o las dos'),
  alcance: z.enum(['todos', 'segmentado']),
  unidades: z.array(z.number()),
  regimenes: z.array(z.enum(['losep', 'codigo_trabajo', 'servicios_profesionales'])),
  abre_el: z.string().min(1, 'Indique cuándo abre'),
  cierra_el: z.string().min(1, 'Indique cuándo cierra'),
})
  .refine((v) => v.alcance === 'todos' || v.unidades.length > 0 || v.regimenes.length > 0, {
    path: ['unidades'],
    message: 'Elija al menos una unidad o un régimen, o pídala a todos',
  })
  .refine((v) => !v.abre_el || !v.cierra_el || v.cierra_el >= v.abre_el, {
    path: ['cierra_el'],
    message: 'La fecha de cierre no puede ser anterior a la de apertura',
  })

export type CampanaDocumentosFormData = z.infer<typeof campanaDocumentosSchema>

/** La nueva fecha de cierre de una campaña abierta: posterior a la que tiene. */
export const prorrogarCampanaSchema = (cierraEl: string) => z.object({
  cierra_el: z.string()
    .min(1, 'Indique la nueva fecha de cierre')
    .refine((f) => f > cierraEl, 'Tiene que ser posterior a la fecha de cierre actual')
    .refine((f) => f >= fromDateValue(new Date()), 'No puede ser anterior a hoy'),
})

export type ProrrogarCampanaFormData = z.infer<ReturnType<typeof prorrogarCampanaSchema>>
