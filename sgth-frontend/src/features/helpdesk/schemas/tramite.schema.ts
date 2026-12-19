import { z } from 'zod/v4'

/**
 * El trámite de TIC. Que el técnico atienda tickets, que el nivel suba y que
 * la transición exista lo comprueba el backend, y su respuesta cae en el campo.
 */
export const asignarSchema = z.object({
  tecnico_id: z.number({ message: 'Elija el técnico' }),
  unidad_tic_id: z.number().nullable(),
  prioridad: z.enum(['baja', 'media', 'alta', 'urgente']).nullable(),
})
export type AsignarFormData = z.infer<typeof asignarSchema>

/**
 * Resolver. Uno de hardware que llega sin equipo pide el equipo atendido o
 * marcar «No es un equipo del inventario» con su motivo (2026-11-05); que el
 * equipo exista lo comprueba el backend.
 */
export const resolverSchema = z.object({
  solucion: z.string().trim().min(10, 'Escriba la solución (mínimo 10 caracteres)').max(5000, 'Máximo 5000 caracteres'),
  registrar_mantenimiento: z.boolean(),
  tipo_mantenimiento: z.enum(['correctivo', 'preventivo', 'repotenciacion']),
  estado_equipo: z.enum(['disponible', 'en_mantenimiento', 'en_garantia']).nullable(),
  pide_equipo: z.boolean(),
  bien_informatico_id: z.number().nullable(),
  sin_equipo: z.boolean(),
  motivo_sin_equipo: z.string().trim().max(300, 'Máximo 300 caracteres'),
  // Proponer la baja del equipo al resolver (2026-12-16): lo mismo que pide la ficha.
  proponer_baja: z.boolean(),
  baja_motivo: z.enum(['dano_irreparable', 'obsolescencia', 'robo_o_perdida', 'siniestro', 'otro']),
  baja_diagnostico: z.string().trim().max(3000, 'Máximo 3000 caracteres'),
  baja_recomendacion: z.string().trim().max(2000, 'Máximo 2000 caracteres'),
}).superRefine((v, ctx) => {
  // Antes de la salida de abajo: la baja se pide también con el equipo que ya tenía.
  if (v.proponer_baja && v.baja_diagnostico.length < 20) {
    ctx.addIssue({ code: 'custom', message: 'Explique el diagnóstico (mínimo 20 caracteres): es lo que sostiene la baja', path: ['baja_diagnostico'] })
  }
  if (!v.pide_equipo) return
  if (v.sin_equipo) {
    if (v.motivo_sin_equipo.length < 5) ctx.addIssue({ code: 'custom', message: 'Diga por qué (mínimo 5 caracteres)', path: ['motivo_sin_equipo'] })
  } else if (!v.bien_informatico_id) {
    ctx.addIssue({ code: 'custom', message: 'Elija el equipo atendido, o marque que no es del inventario', path: ['bien_informatico_id'] })
  }
})
export type ResolverFormData = z.infer<typeof resolverSchema>

export const cambiarCategoriaSchema = z.object({
  categoria_id: z.number({ message: 'Elija la categoría' }),
  motivo: z.string().trim().min(5, 'Diga por qué se cambia (mínimo 5 caracteres)').max(500, 'Máximo 500 caracteres'),
})
export type CambiarCategoriaFormData = z.infer<typeof cambiarCategoriaSchema>

export const escalarSchema = z.object({
  nivel: z.number().int().min(2).max(3),
  motivo: z.string().trim().min(5, 'Explique por qué se escala (mínimo 5 caracteres)').max(1000, 'Máximo 1000 caracteres'),
  tecnico_id: z.number().nullable(),
})
export type EscalarFormData = z.infer<typeof escalarSchema>
