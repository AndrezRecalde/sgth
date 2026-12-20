/**
 * Claves de consulta de la mesa de ayuda (regla 08). Cualquier paso del
 * trámite cambia el ticket, su conversación y los listados: se invalida `raiz`.
 */
export const clavesHelpdesk = {
  raiz: ['helpdesk'] as const,
  lista: (filtros: unknown, page: number) => ['helpdesk', 'lista', filtros, page] as const,
  uno: (id: number) => ['helpdesk', 'uno', id] as const,
  catalogos: ['helpdesk', 'catalogos'] as const,
  resumen: ['helpdesk', 'resumen'] as const,
  /** Los contratos para escalar ese ticket al proveedor, con el equipo elegido si no tenía (2026-12-20). */
  contratosProveedor: (id: number, bienId: number | null) => ['helpdesk', 'contratos-proveedor', id, bienId] as const,
  config: {
    categorias: ['helpdesk', 'config', 'categorias'] as const,
    slas: ['helpdesk', 'config', 'slas'] as const,
    tecnicos: ['helpdesk', 'config', 'tecnicos'] as const,
    problemas: ['helpdesk', 'config', 'problemas'] as const,
  },
}
