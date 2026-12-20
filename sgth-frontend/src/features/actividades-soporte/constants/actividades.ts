import type { FiltrosActividadesSoporte, TipoActividadSoporte } from '../services/actividadesSoporteService'

/** Claves de consulta (regla 08). */
export const clavesActividadesSoporte = {
  raiz: ['tic', 'actividades-soporte'] as const,
  informe: (filtros: FiltrosActividadesSoporte) => ['tic', 'actividades-soporte', filtros] as const,
  tecnicos: ['tic', 'actividades-soporte', 'tecnicos'] as const,
}

/**
 * El orden y el nombre de cada tipo en los totales, como el resumen del
 * backend, con su singular para cuando la cantidad es uno.
 */
export const TIPOS_ACTIVIDAD: { tipo: TipoActividadSoporte; etiqueta: string; singular: string }[] = [
  { tipo: 'ticket', etiqueta: 'Tickets resueltos', singular: 'Ticket resuelto' },
  { tipo: 'actividad', etiqueta: 'Actividades relevantes', singular: 'Actividad relevante' },
  { tipo: 'mantenimiento', etiqueta: 'Mantenimientos', singular: 'Mantenimiento' },
  { tipo: 'entrega', etiqueta: 'Préstamos entregados', singular: 'Préstamo entregado' },
  { tipo: 'recepcion', etiqueta: 'Préstamos recibidos', singular: 'Préstamo recibido' },
  { tipo: 'consumible', etiqueta: 'Consumibles entregados', singular: 'Consumible entregado' },
  { tipo: 'baja', etiqueta: 'Bajas propuestas', singular: 'Baja propuesta' },
  { tipo: 'constatacion', etiqueta: 'Constataciones', singular: 'Constatación' },
  { tipo: 'escalamiento', etiqueta: 'Escalados al proveedor', singular: 'Escalado al proveedor' },
  { tipo: 'gestion_proveedor', etiqueta: 'Gestionados con el proveedor', singular: 'Gestionado con el proveedor' },
]

/** Lo que no es ticket ni mantenimiento: va en una sola tarjeta, con su desglose. */
export const OTROS_TIPOS: TipoActividadSoporte[] = ['entrega', 'recepcion', 'consumible', 'baja', 'constatacion', 'escalamiento', 'gestion_proveedor']
