import type { TipoSoporte } from '../services/tipos'

/**
 * Qué hizo TIC en un ticket (2026-12-19; docs/diseno-mantenimientos-y-proveedor-tic.md,
 * §3A). Lo elige el técnico al resolver: quien llama no sabe qué tiene el
 * equipo. Los de mantenimiento se eligen por el motivo, no por la tarea:
 * limpiar los rodillos de una impresora que falló es un correctivo.
 */
export const TIPOS_SOPORTE: { value: TipoSoporte; label: string; ayuda: string; mantenimiento: boolean }[] = [
  {
    value: 'soporte_usuarios', label: 'Soporte a usuarios', mantenimiento: false,
    ayuda: 'Orientar o capacitar; cuentas, contraseñas, permisos o el uso de un programa. No se toca el equipo.',
  },
  {
    value: 'soporte_software', label: 'Soporte de software', mantenimiento: false,
    ayuda: 'Instalar, actualizar, configurar o reinstalar programas, controladores o el sistema.',
  },
  {
    value: 'soporte_hardware', label: 'Soporte de hardware', mantenimiento: false,
    ayuda: 'Conectar, configurar o cambiar un cable o un periférico; revisar sin intervenir el equipo.',
  },
  {
    value: 'correctivo', label: 'Mantenimiento correctivo', mantenimiento: true,
    ayuda: 'Se reparó el equipo, con limpieza o cambio de piezas, para corregir una falla. Queda en su ficha.',
  },
  {
    value: 'preventivo', label: 'Mantenimiento preventivo', mantenimiento: true,
    ayuda: 'Programado, antes de que el equipo falle. Queda en su ficha.',
  },
  {
    value: 'repotenciacion', label: 'Repotenciación', mantenimiento: true,
    ayuda: 'Se mejoró el equipo: un disco SSD, más memoria. Queda en su ficha.',
  },
]

/** Solo en un pedido de consumibles que TIC entregó de lo que guarda, sin Bodega. */
export const ENTREGA_CONSUMIBLES = {
  value: 'entrega_consumibles' as const, label: 'Entrega de consumibles', mantenimiento: false,
  ayuda: 'TIC entregó el consumible de lo que guarda, sin pasar por Bodega.',
}

export const ETIQUETA_TIPO_SOPORTE: Record<TipoSoporte, string> = {
  ...Object.fromEntries(TIPOS_SOPORTE.map((t) => [t.value, t.label])) as Record<Exclude<TipoSoporte, 'entrega_consumibles'>, string>,
  entrega_consumibles: ENTREGA_CONSUMIBLES.label,
}

/** Si el tipo deja el mantenimiento en la ficha del equipo. */
export const dejaMantenimiento = (tipo: TipoSoporte | null | undefined) =>
  TIPOS_SOPORTE.some((t) => t.value === tipo && t.mantenimiento)
