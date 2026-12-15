/**
 * Claves de consulta del inventario, del recurso a lo particular (regla 08).
 * `clavesInventario.raiz` invalida todo: un cambio de catálogo cambia lo que
 * muestran los listados y las fichas.
 */
export const clavesInventario = {
  raiz: ['inventario-ti'] as const,

  bienes: {
    todos: ['inventario-ti', 'bienes'] as const,
    lista: (filtros: unknown, page: number) => ['inventario-ti', 'bienes', 'lista', filtros, page] as const,
    uno: (id: number) => ['inventario-ti', 'bienes', id] as const,
    historial: (id: number) => ['inventario-ti', 'bienes', id, 'historial'] as const,
  },

  mantenimientos: {
    todos: ['inventario-ti', 'mantenimientos'] as const,
    lista: (filtros: unknown, page: number) => ['inventario-ti', 'mantenimientos', 'lista', filtros, page] as const,
    tecnicos: ['inventario-ti', 'mantenimientos', 'tecnicos'] as const,
    ticketReciente: (bienId: number) => ['inventario-ti', 'mantenimientos', 'ticket-reciente', bienId] as const,
  },

  bajas: {
    todos: ['inventario-ti', 'bajas'] as const,
    lista: (filtros: unknown, page: number) => ['inventario-ti', 'bajas', 'lista', filtros, page] as const,
  },

  catalogos: {
    todos: ['inventario-ti', 'catalogos'] as const,
    formularios: ['inventario-ti', 'catalogos', 'formularios'] as const,
    tipos: ['inventario-ti', 'catalogos', 'tipos'] as const,
    marcas: ['inventario-ti', 'catalogos', 'marcas'] as const,
    ubicaciones: ['inventario-ti', 'catalogos', 'ubicaciones'] as const,
    contratos: ['inventario-ti', 'catalogos', 'contratos'] as const,
  },

  constataciones: {
    todas: ['inventario-ti', 'constataciones'] as const,
    una: (id: number) => ['inventario-ti', 'constataciones', id] as const,
  },

  campanias: {
    todas: ['inventario-ti', 'campanias'] as const,
    una: (id: number) => ['inventario-ti', 'campanias', id] as const,
  },

  ubicaciones: {
    porUnidad: ['inventario-ti', 'ubicaciones', 'por-unidad'] as const,
    sugerida: (unidadId: number | null, servidorId: number | null) => ['inventario-ti', 'ubicaciones', 'sugerida', unidadId, servidorId] as const,
  },

  /** Los bienes de Olympo: solo se leen, así que nada del inventario los invalida. */
  institucionales: {
    lista: (filtros: unknown, page: number) => ['inventario-ti', 'institucionales', 'lista', filtros, page] as const,
    filtros: ['inventario-ti', 'institucionales', 'filtros'] as const,
    uno: (id: number) => ['inventario-ti', 'institucionales', id] as const,
  },
}
