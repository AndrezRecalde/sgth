import { z } from 'zod/v4'
import { llevaNumeroDeContrato } from '../utils/nombramiento'

/**
 * Los datos con los que nace el vínculo al aprobar un Ingreso y Vinculación.
 *
 * La remuneración es obligatoria porque el vínculo se materializa en este acto y
 * no admite quedar a medias: el backend la exige en
 * `MovimientoPersonalStateService::validarDatosPropuestos()`, y pedirla aquí
 * evita gastar el viaje para que la rechace. Se pide aquí y no al crear la
 * acción porque en Código del Trabajo y Servicios Profesionales se negocia en el
 * contrato — no se deriva del puesto como en el régimen LOSEP.
 *
 * El número de contrato, solo si el vínculo nace de uno: el nombramiento
 * permanente no lo tiene (hallazgo T9). Por eso el esquema depende de la
 * modalidad: `completarVinculoSchemaPara()`.
 */
const base = z.object({
  numero_contrato: z
    .string()
    .trim()
    .max(100, 'No puede exceder los 100 caracteres')
    .optional()
    .nullable(),

  remuneracion_propuesta: z.number({
    message: 'Indique la remuneración mensual unificada',
  }).min(0, 'No puede ser negativa'),

  resolucion_numero: z
    .string()
    .trim()
    .max(100, 'No puede exceder los 100 caracteres')
    .optional()
    .nullable(),

  partida_presupuestaria_id: z.number().optional().nullable(),

  puede_marcar: z.boolean(),

  fecha_fin_propuesta: z.string().optional().nullable(),
})

const conNumeroDeContrato = base.extend({
  numero_contrato: z
    .string()
    .trim()
    .min(1, 'El contrato nace con este número: regístrelo')
    .max(100, 'No puede exceder los 100 caracteres'),
})

/** El esquema para esa modalidad: con el número de contrato obligatorio si lo lleva. */
export function completarVinculoSchemaPara(nombramiento?: string | null) {
  return llevaNumeroDeContrato(nombramiento) ? conNumeroDeContrato : base
}

export type CompletarVinculoFormData = z.infer<typeof base>
