import { z } from 'zod/v4'

/**
 * Por qué se ausenta el Prefecto. Son los de una autoridad electa: la comisión
 * de servicios es de los servidores (LOSEP, Art. 30) y no se le concede. Se
 * ofrecía hasta el 2026-12-07; un viaje o una gestión institucional que lo
 * aleja más de tres días va como «otro», con su oficio. Los mismos que acepta
 * `RegistrarSubrogacionPorLeyRequest`.
 */
export const MOTIVOS_DE_LA_AUSENCIA_DEL_PREFECTO = ['vacaciones', 'licencia', 'enfermedad', 'otro'] as const

/**
 * La subrogación por ley del Viceprefecto que Talento Humano registra a mano
 * (COOTAD Art. 52 núm. 1; fase 4.1b). La licencia y las vacaciones del Consejo
 * la preparan solas; esta es para las demás ausencias del Prefecto, o para
 * cuando no se pudo preparar. Que pase de tres días lo dice el backend.
 */
export const subrogacionPorLeySchema = z
  .object({
    fecha_inicio: z.string().min(1, 'Indique desde cuándo'),
    fecha_fin: z.string().min(1, 'Indique hasta cuándo'),
    motivo: z.enum(MOTIVOS_DE_LA_AUSENCIA_DEL_PREFECTO, { error: 'Indique el motivo de la ausencia' }),
    resolucion_numero: z
      .string()
      .trim()
      .min(1, 'Indique el oficio que comunica la ausencia o la resolución del Consejo')
      .max(100, 'Máximo 100 caracteres'),
    observacion: z.string().max(1000, 'Máximo 1000 caracteres').optional().nullable(),
  })
  .refine((d) => !d.fecha_inicio || !d.fecha_fin || d.fecha_fin > d.fecha_inicio, {
    path: ['fecha_fin'],
    message: 'Termina después de empezar',
  })

export type SubrogacionPorLeyFormData = z.infer<typeof subrogacionPorLeySchema>
