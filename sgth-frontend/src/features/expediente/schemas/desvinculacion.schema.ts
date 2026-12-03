import { z } from 'zod/v4'

/*
| Los tres formularios de la desvinculación (fases 7.4a y 7.4b). Vivían en
| `useState`, sin esquema: el asterisco iba fijo, los campos sin el estilo de
| casa y el botón quedaba gris sin decir por qué —la resolución pedía tres
| caracteres—. Ahora lo dice el campo (revisión de diseño de Acciones de
| Personal, 2026-12-02). Los topes son los de `DesvinculacionController`.
*/

/** La indemnización que pagó Financiero, con la resolución que la dispuso. */
export const indemnizacionSchema = z.object({
  concepto: z.enum(['jubilacion', 'retiro_voluntario', 'supresion', 'despido', 'otro'], {
    message: 'Elija el concepto',
  }),
  monto: z.number({ message: 'Indique el monto pagado' }).gt(0, 'Mayor que cero').max(9_999_999),
  resolucion: z.string().trim().min(3).max(150),
})

export type IndemnizacionFormData = z.infer<typeof indemnizacionSchema>

/** La devolución de la indemnización, que levanta la prohibición de reingreso. */
export const devolucionIndemnizacionSchema = z.object({
  fecha: z.string({ message: 'Indique la fecha de la devolución' }).min(1, 'Indique la fecha de la devolución'),
  documento: z.string().trim().min(3).max(150),
})

export type DevolucionIndemnizacionFormData = z.infer<typeof devolucionIndemnizacionSchema>

/** La devolución de un bien a cargo de quien sale. */
export const devolucionBienSchema = z.object({
  fecha_devolucion: z.string({ message: 'Indique la fecha de devolución' }).min(1, 'Indique la fecha de devolución'),
  observaciones: z.string().trim().max(1000).optional(),
})

export type DevolucionBienFormData = z.infer<typeof devolucionBienSchema>
