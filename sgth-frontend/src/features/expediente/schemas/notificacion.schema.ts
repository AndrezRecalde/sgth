import { z } from 'zod/v4'

/**
 * Notificar la acción al servidor (Reglamento a la LOSEP, Art. 22; diseño,
 * 6.4; fase 6.3a). Por el portal, nada más que pedir: el documento aparece en
 * su portal y le llega al correo. En persona, si la recibió o se negó, y la
 * negativa con la razón y un testigo. Las reglas son las de
 * `TransicionarMovimientoRequest`.
 */
export const notificacionSchema = z.object({
  medio: z.enum(['portal', 'personal']),
  resultado: z.enum(['recibida', 'negada']).nullable().optional(),
  razon: z.string().max(500, 'Máximo 500 caracteres').nullable().optional(),
  testigo_nombre: z.string().max(150, 'Máximo 150 caracteres').nullable().optional(),
  // Diez dígitos, como toda cédula del sistema. Admitía de seis a trece
  // caracteres cualesquiera, y la cédula del testigo sale impresa en el acta
  // de la negativa (N9).
  testigo_cedula: z.string().max(10, 'La cédula tiene diez dígitos').nullable().optional(),
}).superRefine((d, ctx) => {
  if (d.medio !== 'personal') return

  if (!d.resultado) {
    ctx.addIssue({ path: ['resultado'], code: 'custom', message: 'Indique si la recibió o si se negó' })
  }
  if (d.resultado === 'negada') {
    if ((d.razon?.trim().length ?? 0) < 5) {
      ctx.addIssue({ path: ['razon'], code: 'custom', message: 'Indique por qué se negó a recibirla' })
    }
    if (!d.testigo_nombre?.trim()) {
      ctx.addIssue({ path: ['testigo_nombre'], code: 'custom', message: 'Indique el nombre del testigo' })
    }
    const cedula = d.testigo_cedula?.trim() ?? ''

    if (!cedula) {
      ctx.addIssue({ path: ['testigo_cedula'], code: 'custom', message: 'Indique la cédula del testigo' })
    } else if (!/^\d{10}$/.test(cedula)) {
      ctx.addIssue({ path: ['testigo_cedula'], code: 'custom', message: 'La cédula tiene diez dígitos' })
    }
  }
})

export type NotificacionFormData = z.infer<typeof notificacionSchema>
