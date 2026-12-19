import { z } from 'zod/v4'
import { TIPOS_SOPORTE } from '../constants/soporte'

const categoria = z.number({ message: 'Elija de qué se trata' })
const asunto = z.string().trim().min(5, 'Resuma el problema (mínimo 5 caracteres)').max(200, 'Máximo 200 caracteres')
const descripcion = z.string().trim().min(10, 'Cuéntenos qué pasa (mínimo 10 caracteres)').max(5000, 'Máximo 5000 caracteres')
const comentario = z.string().trim().max(2000, 'Máximo 2000 caracteres')

/**
 * Abrir un ticket con el formulario libre («Otro problema») y escribir en él.
 * Que el equipo sea uno de los suyos y que la categoría esté activa lo
 * comprueba el backend, y su respuesta cae en el campo.
 */
export const nuevoTicketSchema = z.object({
  categoria_id: categoria,
  asunto,
  descripcion,
  bien_informatico_id: z.number().nullable(),
  archivo: z.instanceof(File).nullable(),
})
export type NuevoTicketFormData = z.infer<typeof nuevoTicketSchema>

/**
 * Pedir ayuda con un problema frecuente (2026-11-05): lo demás lo pone el
 * problema. El comentario y el equipo son opcionales.
 */
export const conProblemaSchema = z.object({
  comentario,
  bien_informatico_id: z.number().nullable(),
})
export type ConProblemaFormData = z.infer<typeof conProblemaSchema>

/**
 * El que registra TIC: a nombre de quién y la prioridad, y el problema
 * frecuente o, sin él, la categoría, el asunto y la descripción. Desde el
 * 2026-12-14 lo decide el interruptor «Es un problema frecuente»: encendido,
 * el problema es obligatorio. Con «Asignarlo ahora», también el técnico.
 *
 * Quién pide la ayuda se exige dentro del `superRefine`, no en su campo: un
 * campo que falla detiene el `superRefine`, y el formulario mostraba solo
 * «Elija quién pide la ayuda» y callaba el problema, la categoría o el asunto
 * hasta un segundo intento.
 */
export const registroTicketSchema = z.object({
  servidor_id: z.number().optional(),
  prioridad: z.enum(['baja', 'media', 'alta', 'urgente']),
  con_problema: z.boolean(),
  problema_frecuente_id: z.number().nullable(),
  /** «Asignarlo ahora» (2026-12-14), solo para quien reparte. */
  asignar: z.boolean(),
  tecnico_id: z.number().nullable(),
  categoria_id: z.number().optional(),
  asunto: z.string(),
  descripcion: z.string(),
  comentario,
  bien_informatico_id: z.number().nullable(),
  archivo: z.instanceof(File).nullable(),
}).superRefine((v, ctx) => {
  if (!v.servidor_id) ctx.addIssue({ code: 'custom', message: 'Elija quién pide la ayuda', path: ['servidor_id'] })
  if (v.asignar && !v.tecnico_id) ctx.addIssue({ code: 'custom', message: 'Elija el técnico', path: ['tecnico_id'] })
  if (v.con_problema) {
    if (!v.problema_frecuente_id) ctx.addIssue({ code: 'custom', message: 'Elija el problema frecuente', path: ['problema_frecuente_id'] })
    return
  }
  const libre = z.object({ categoria_id: categoria, asunto, descripcion }).safeParse(v)
  libre.error?.issues.forEach((i) => ctx.addIssue({ code: 'custom', message: i.message, path: i.path }))
})
export type RegistroTicketFormData = z.infer<typeof registroTicketSchema>

/**
 * Una actividad relevante que pidió el Jefe de TIC (2026-12-14). Ya realizada,
 * lleva el día y lo que se hizo; que ese día sea de este mes y no anterior al
 * pedido lo comprueba el backend, y su respuesta cae en el campo.
 *
 * Ya realizada lleva también su tipo de soporte (2026-12-19); uno de
 * mantenimiento pide el equipo, porque ahí queda.
 */
export const actividadSchema = z.object({
  asunto: z.string().trim().min(5, 'Resuma lo que le pidieron (mínimo 5 caracteres)').max(200),
  descripcion: z.string().trim().min(10, 'Cuente qué le pidieron (mínimo 10 caracteres)').max(5000),
  referencia_pedido: z.string().trim().max(150),
  pedido_en: z.string().min(1, 'Indique cuándo se la pidieron'),
  bien_informatico_id: z.number().nullable(),
  archivo: z.instanceof(File).nullable(),
  realizada: z.boolean(),
  realizada_en: z.string().nullable(),
  solucion: z.string().trim().max(5000),
  tipo_soporte: z.enum(['soporte_usuarios', 'soporte_software', 'soporte_hardware', 'correctivo', 'preventivo', 'repotenciacion']).nullable(),
}).superRefine((v, ctx) => {
  if (!v.realizada) return
  if (!v.realizada_en) ctx.addIssue({ code: 'custom', message: 'Indique el día en que la realizó', path: ['realizada_en'] })
  if (v.solucion.length < 10) ctx.addIssue({ code: 'custom', message: 'Cuente qué hizo (mínimo 10 caracteres)', path: ['solucion'] })
  if (!v.tipo_soporte) ctx.addIssue({ code: 'custom', message: 'Elija el tipo de soporte que dio', path: ['tipo_soporte'] })
  else if (TIPOS_SOPORTE.find((t) => t.value === v.tipo_soporte)?.mantenimiento && !v.bien_informatico_id) {
    ctx.addIssue({ code: 'custom', message: 'Indique el equipo: un mantenimiento queda en su ficha', path: ['bien_informatico_id'] })
  }
})
export type ActividadFormData = z.infer<typeof actividadSchema>

export const mensajeSchema = z.object({
  comentario: z.string().trim().min(1, 'Escriba el mensaje').max(2000, 'Máximo 2000 caracteres'),
  archivo: z.instanceof(File).nullable(),
  /** Solo quien atiende: el backend lo ignora si escribe el solicitante. */
  interno: z.boolean(),
})
export type MensajeFormData = z.infer<typeof mensajeSchema>

export const confirmarSchema = z.object({
  calificacion: z.number().int().min(1).max(5).nullable(),
  comentario: z.string().trim().max(1000, 'Máximo 1000 caracteres'),
})
export type ConfirmarFormData = z.infer<typeof confirmarSchema>
