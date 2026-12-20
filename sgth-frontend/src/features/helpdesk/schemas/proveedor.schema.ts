import { z } from 'zod/v4'
import { noEsFutura } from '@/lib/fecha'
import { resuelveElTicket } from '../constants/proveedor'

/**
 * Escalar al proveedor (§4.2): el contrato y el diagnóstico de TIC, que va en
 * el requerimiento. Si el ticket no tiene equipo, se elige: su mantenimiento
 * queda en la ficha. Que el contrato esté vigente y su administrador reciba el
 * aviso lo comprueba el backend.
 */
export const escalarProveedorSchema = z.object({
  // Vacío mientras no se elige: el formulario lo vacía al cambiar de equipo.
  // Se exige en el campo, no en el superRefine, para que el error salga con
  // los demás. `: boolean` para que el tipo siga admitiendo el vacío: uno solo
  // para el formulario y para lo validado, como en el resto del repositorio.
  contrato_vigencia_id: z.number().nullable().refine((v): boolean => v !== null, { message: 'Elija el contrato' }),
  diagnostico: z.string().trim().min(20, 'Escriba el diagnóstico de TIC (mínimo 20 caracteres): va en el requerimiento').max(3000),
  /** El ticket ya trae su equipo: no se pide. */
  con_equipo: z.boolean(),
  bien_informatico_id: z.number().nullable(),
}).superRefine((v, ctx) => {
  if (!v.con_equipo && !v.bien_informatico_id) {
    ctx.addIssue({ code: 'custom', message: 'Elija el equipo que atenderá el proveedor', path: ['bien_informatico_id'] })
  }
})
export type EscalarProveedorFormData = z.infer<typeof escalarProveedorSchema>

/** Devolverlo a TIC antes de recibirlo: no corresponde a ese contrato. */
export const devolverProveedorSchema = z.object({
  motivo: z.string().trim().min(10, 'Explique por qué lo devuelve (mínimo 10 caracteres)').max(1000),
})
export type DevolverProveedorFormData = z.infer<typeof devolverProveedorSchema>

/**
 * El veredicto (§4.6). Sin valor de entrada: lo elige quien leyó el informe
 * del proveedor. Su técnico firma la constancia si lo resolvió. La fecha no
 * puede ser futura ni anterior al escalamiento (esto último, el backend).
 */
export const veredictoSchema = z.object({
  veredicto: z.enum(['atendido', 'reemplazado', 'no_cubierto', 'sin_arreglo']).nullable(),
  resolucion_proveedor: z.string().trim().min(10, 'Escriba lo que hizo o dijo el proveedor (mínimo 10 caracteres)').max(5000),
  atendido_en: z.string().min(1, 'Indique cuándo atendió el proveedor'),
  tecnico_proveedor: z.string().trim().max(150),
  estado_equipo: z.enum(['disponible', 'en_uso', 'en_mantenimiento', 'en_garantia']).nullable(),
  informe: z.instanceof(File).nullable(),
}).superRefine((v, ctx) => {
  if (!v.veredicto) ctx.addIssue({ code: 'custom', message: 'Elija lo que dijo el proveedor', path: ['veredicto'] })
  if (resuelveElTicket(v.veredicto) && !v.tecnico_proveedor) {
    ctx.addIssue({ code: 'custom', message: 'Indique quién atendió por el proveedor: firma la constancia', path: ['tecnico_proveedor'] })
  }
  if (!noEsFutura(v.atendido_en)) ctx.addIssue({ code: 'custom', message: 'La fecha de atención no puede ser posterior a hoy', path: ['atendido_en'] })
})
export type VeredictoFormData = z.infer<typeof veredictoSchema>
