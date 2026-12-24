import { z } from 'zod/v4'
import { hoyIso } from '@/lib/fecha'

/*
| Los formularios del calendario de feriados (docs/diseno-feriados.md, 4.2 a
| 4.4). Los días que ya se descansan los conoce el backend.
*/

const norma = z.string().trim().max(255)

/** Registrar un feriado local o una suspensión de la jornada. */
export const diaNoLaborableSchema = z
  .object({
    tipo: z.enum(['local', 'suspension']),
    nombre: z.string().trim().min(1, 'Escriba el nombre').max(150),
    fecha: z.string().min(1, 'Elija la fecha'),
    descanso: z.string(),
    se_repite: z.boolean(),
    norma,
  })
  .refine((d) => d.tipo === 'suspension' || !!d.descanso, {
    path: ['descanso'],
    message: 'Elija el día en que se descansa',
    when: () => true,
  })
  .refine((d) => d.tipo !== 'suspension' || !!d.norma, {
    path: ['norma'],
    message: 'Escriba el decreto o la resolución que la dispone',
    when: () => true,
  })
  // Un día que ya pasó se corrige con la norma que lo respalda (D8).
  .refine((d) => d.tipo === 'suspension' || !d.descanso || d.descanso >= hoyIso() || !!d.norma, {
    path: ['norma'],
    message: 'Ese día ya pasó: escriba la norma que lo respalda',
    when: () => true,
  })

export type DiaNoLaborableFormData = z.infer<typeof diaNoLaborableSchema>

/** Cambiar el día en que se descansa un feriado. */
export const cambiarDescansoSchema = z.object({
  descanso: z.string().min(1, 'Elija el día en que se descansa'),
  norma: norma.min(1, 'Escriba la norma que lo dispone'),
})

export type CambiarDescansoFormData = z.infer<typeof cambiarDescansoSchema>

export const confirmarCalendarioSchema = z.object({ norma })

export type ConfirmarCalendarioFormData = z.infer<typeof confirmarCalendarioSchema>
