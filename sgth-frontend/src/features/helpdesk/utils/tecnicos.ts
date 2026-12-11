import type { CatalogosHelpdesk } from '../services/tipos'

export type Opcion = { value: string; label: string }

const SIN_SUBUNIDAD = 'Sin subunidad asignada'

/**
 * Los técnicos agrupados por subunidad de TIC (D6), con su nivel y, para quien
 * reparte, lo que tiene en curso. El área del ticket va primero y los sin
 * subunidad al final: antes salían en el orden en que llegaban y el área que
 * importaba quedaba fuera de la vista (prueba funcional de Tecnologías).
 */
export function tecnicosPorSubunidad(
  catalogos: CatalogosHelpdesk | undefined,
  areaPrimero: number | null = null,
): { group: string; items: Opcion[] }[] {
  if (!catalogos) return []
  const grupos = new Map<string, { orden: number; items: Opcion[] }>()
  const subunidad = (id: number | null) => catalogos.subunidades.find((u) => u.id === id)
  catalogos.tecnicos.forEach((t) => {
    const area = subunidad(t.unidad_tic_id)
    const grupo = area?.nombre ?? SIN_SUBUNIDAD
    const orden = !area ? 2 : areaPrimero !== null && area.id === areaPrimero ? 0 : 1
    const partes = [t.nombre, t.nivel ? `nivel ${t.nivel}` : null, t.en_curso !== undefined ? `${t.en_curso} en curso` : null]
    const actual = grupos.get(grupo) ?? { orden, items: [] }
    grupos.set(grupo, { orden, items: [...actual.items, { value: String(t.id), label: partes.filter(Boolean).join(' · ') }] })
  })
  return [...grupos]
    .sort(([a, x], [b, y]) => x.orden - y.orden || a.localeCompare(b, 'es'))
    .map(([group, { items }]) => ({ group, items }))
}
