import type { CatalogosHelpdesk, ProblemaOfrecido } from '../services/tipos'

/**
 * Los problemas frecuentes en el orden de TIC. Si el servidor parte de uno de
 * sus equipos («Mis bienes»), los de hardware van primero: antes salían los
 * siete en el mismo orden y el que importaba podía quedar al final.
 */
export function ordenarProblemas(catalogos: CatalogosHelpdesk | undefined, desdeEquipo: boolean): ProblemaOfrecido[] {
  const problemas = catalogos?.problemas ?? []
  if (!desdeEquipo) return problemas
  const esHardware = (p: ProblemaOfrecido) => catalogos?.categorias.find((c) => c.id === p.categoria_id)?.es_hardware ?? false
  return [...problemas.filter(esHardware), ...problemas.filter((p) => !esHardware(p))]
}
