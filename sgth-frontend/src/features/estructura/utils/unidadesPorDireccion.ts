import type { UnidadAdministrativa } from '@/types/api'

type Unidad = Pick<UnidadAdministrativa, 'id' | 'nombre' | 'nivel' | 'unidad_padre_id' | 'estado'>
type Opcion = { value: string; label: string }
export type GrupoDeUnidades = { group: string; items: Opcion[] }

/** Las direcciones son el nivel 2 del orgánico; el 1 es la institución entera. */
const NIVEL_DIRECCION = 2

const nombre = (u: Unidad) => u.nombre ?? ''
const porNombre = (a: Unidad, b: Unidad) => nombre(a).localeCompare(nombre(b), 'es')
const opcion = (u: Unidad): Opcion => ({ value: String(u.id), label: nombre(u) })

/**
 * Las unidades para elegir en un formulario, agrupadas por dirección: cada
 * grupo trae la dirección y, debajo, sus subunidades. Antes salía la lista
 * entera por nivel y nombre, con la institución primero y cada subunidad
 * suelta, sin decir de qué dirección era (2026-12-17).
 *
 * La institución no se ofrece: elegirla es lo mismo que no acotar. Lo que no
 * cae en ninguna dirección —una subunidad sin la suya en la lista, o el valor
 * ya guardado en un equipo viejo, como la institución— va en «Otras», para que
 * el campo lo siga mostrando.
 */
export function unidadesPorDireccion(unidades: Unidad[], actual: number | null = null): GrupoDeUnidades[] {
  const direcciones = unidades.filter((u) => u.nivel === NIVEL_DIRECCION).sort(porNombre)
  const grupos = direcciones.map((d) => ({
    group: nombre(d),
    items: [d, ...unidades.filter((u) => u.unidad_padre_id === d.id && u.nivel !== NIVEL_DIRECCION).sort(porNombre)].map(opcion),
  }))

  const ofrecidas = new Set(grupos.flatMap((g) => g.items.map((i) => i.value)))
  const otras = unidades
    .filter((u) => !ofrecidas.has(String(u.id)) && ((u.nivel ?? 0) > NIVEL_DIRECCION || u.id === actual))
    .sort(porNombre)

  return otras.length ? [...grupos, { group: 'Otras', items: otras.map(opcion) }] : grupos
}

/**
 * Solo las direcciones activas, por nombre: lo que se elige para acotar una
 * constatación física o una campaña de preventivo, que traen los equipos de
 * sus subunidades (2026-12-17). Si un valor ya guardado no es una de ellas
 * —una campaña de antes, con una subunidad—, va al final para que el campo lo
 * siga mostrando.
 */
export function direccionesParaElegir(unidades: Unidad[], guardadas: number[] = []): Opcion[] {
  const direcciones = unidades.filter((u) => u.nivel === NIVEL_DIRECCION && u.estado !== false).sort(porNombre)
  const ofrecidas = new Set(direcciones.map((d) => d.id))
  const otras = unidades.filter((u) => guardadas.includes(u.id) && !ofrecidas.has(u.id)).sort(porNombre)

  return [...direcciones, ...otras].map(opcion)
}
