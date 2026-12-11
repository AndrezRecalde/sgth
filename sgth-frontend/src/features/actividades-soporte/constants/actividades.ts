import type { FiltrosActividadesSoporte, TipoActividadSoporte } from '../services/actividadesSoporteService'

/** Claves de consulta (regla 08). */
export const clavesActividadesSoporte = {
  raiz: ['tic', 'actividades-soporte'] as const,
  informe: (filtros: FiltrosActividadesSoporte) => ['tic', 'actividades-soporte', filtros] as const,
  tecnicos: ['tic', 'actividades-soporte', 'tecnicos'] as const,
}

/** El orden y el nombre de cada tipo en los totales, como el resumen del backend. */
export const TIPOS_ACTIVIDAD: { tipo: TipoActividadSoporte; etiqueta: string }[] = [
  { tipo: 'ticket', etiqueta: 'Tickets resueltos' },
  { tipo: 'mantenimiento', etiqueta: 'Mantenimientos' },
  { tipo: 'entrega', etiqueta: 'Préstamos entregados' },
  { tipo: 'recepcion', etiqueta: 'Préstamos recibidos' },
  { tipo: 'consumible', etiqueta: 'Consumibles entregados' },
  { tipo: 'baja', etiqueta: 'Bajas propuestas' },
  { tipo: 'constatacion', etiqueta: 'Constataciones' },
]
