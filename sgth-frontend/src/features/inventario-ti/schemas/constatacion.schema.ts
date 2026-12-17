import { z } from 'zod/v4'

/**
 * Abrir una constatación: el lugar que se recorre, si es el piso entero o solo
 * unas direcciones con sus subunidades, y si participa Activos Fijos y Bodega.
 */
const constatacionBase = z.object({
  nombre: z.string().trim().min(3, 'Mínimo 3 caracteres').max(150, 'Máximo 150 caracteres'),
  ubicacion_id: z.number({ message: 'Elija la ubicación que va a recorrer' }),
  /** Apagado, el piso entero; encendido, solo las direcciones de `unidades`. */
  por_unidades: z.boolean(),
  unidades: z.array(z.number()),
  participa_activos_fijos: z.boolean(),
  observaciones: z.string().trim().max(2000, 'Máximo 2000 caracteres'),
})

export const constatacionSchema = constatacionBase.superRefine((v, ctx) => {
  if (v.por_unidades && v.unidades.length === 0) {
    ctx.addIssue({ code: 'custom', path: ['unidades'], message: 'Elija al menos una unidad' })
  }
})
export type ConstatacionFormData = z.infer<typeof constatacionSchema>

/** Los campos del formulario, para llevar a cada uno su error del servidor. */
export const CAMPOS_CONSTATACION = Object.keys(constatacionBase.shape)

/** Lo que se lee o se escribe: el código institucional, o la URL de la etiqueta QR. */
export const escaneoSchema = z.object({
  codigo: z.string().trim().min(1, 'Escriba el código del equipo').max(300, 'Máximo 300 caracteres'),
})
export type EscaneoFormData = z.infer<typeof escaneoSchema>

/** Cerrar: lo que no apareció queda como no encontrado. Las observaciones van al acta. */
export const cierreConstatacionSchema = z.object({
  observaciones: z.string().trim().max(2000, 'Máximo 2000 caracteres'),
})
export type CierreConstatacionFormData = z.infer<typeof cierreConstatacionSchema>
