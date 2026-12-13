import type { PuestoConRelaciones } from '@/types/api'

export type OcupanteDelPuesto = NonNullable<PuestoConRelaciones['ocupantes']>[number]

/*
| Cuántos ocupan un puesto, por modalidad: «2 permanentes · 1 ocasional en
| reemplazo». La columna «Ocupantes» del listado mostraba los nombres, y con
| tres personas en un puesto no se veía de un vistazo con qué modalidad lo
| ocupaban. Los nombres quedan en «Ver ocupantes».
|
| El reemplazo de un ausente se cuenta aparte, con su modalidad: no llena una
| plaza, y junto a los demás ocasionales no se notaba por qué la columna
| «Plazas» no había cambiado.
*/

type Modalidad = { singular: string; plural: string }

/** En el orden en que se listan: primero las que llenan una plaza. */
const MODALIDADES: [string, Modalidad][] = [
  ['nombramiento_permanente',     { singular: 'permanente', plural: 'permanentes' }],
  ['nombramiento_provisional',    { singular: 'provisional', plural: 'provisionales' }],
  ['libre_nombramiento_remocion', { singular: 'de libre nombramiento', plural: 'de libre nombramiento' }],
  ['eleccion_popular',            { singular: 'de elección popular', plural: 'de elección popular' }],
  ['codigo_trabajo',              { singular: 'de Código del Trabajo', plural: 'de Código del Trabajo' }],
  ['servicios_ocasionales',       { singular: 'ocasional', plural: 'ocasionales' }],
  ['servicios_profesionales',     { singular: 'profesional', plural: 'profesionales' }],
]

const ORDEN = new Map(MODALIDADES.map(([valor], i) => [valor, i]))
const NOMBRE = new Map(MODALIDADES)

export type GrupoDeOcupantes = {
  clave: string
  cantidad: number
  /** «2 permanentes», «1 ocasional en reemplazo». */
  texto: string
}

/** La posición de su grupo: la modalidad y, dentro de ella, el reemplazo al final. */
const posicion = (o: OcupanteDelPuesto) =>
  (ORDEN.get(o.tipo_nombramiento ?? '') ?? MODALIDADES.length) * 2 + (o.es_reemplazo ? 1 : 0)

/**
 * Una modalidad que el frontend aún no conoce se nombra con su etiqueta del
 * API, y una sin registrar se dice: contarla en otra sería un dato falso.
 */
function nombreDe(o: OcupanteDelPuesto): Modalidad {
  const conocida = NOMBRE.get(o.tipo_nombramiento ?? '')
  if (conocida) return conocida
  const etiqueta = o.modalidad ?? 'sin modalidad'
  return { singular: etiqueta, plural: etiqueta }
}

/** Los grupos de un puesto, en orden. Lista vacía si no lo ocupa nadie. */
export function ocupantesPorModalidad(ocupantes: OcupanteDelPuesto[]): GrupoDeOcupantes[] {
  const grupos = new Map<string, { posicion: number; cantidad: number; nombre: Modalidad; reemplazo: boolean }>()

  for (const o of ocupantes) {
    const clave = `${o.tipo_nombramiento ?? o.modalidad ?? ''}|${o.es_reemplazo ? 'reemplazo' : 'titular'}`
    const grupo = grupos.get(clave)
    if (grupo) grupo.cantidad += 1
    else grupos.set(clave, { posicion: posicion(o), cantidad: 1, nombre: nombreDe(o), reemplazo: o.es_reemplazo === true })
  }

  return [...grupos.entries()]
    .sort(([, a], [, b]) => a.posicion - b.posicion)
    .map(([clave, { cantidad, nombre, reemplazo }]) => ({
      clave,
      cantidad,
      texto: `${cantidad} ${cantidad === 1 ? nombre.singular : nombre.plural}${reemplazo ? ' en reemplazo' : ''}`,
    }))
}

/** «2 permanentes · 1 profesional». */
export const resumenDeOcupantes = (ocupantes: OcupanteDelPuesto[]) =>
  ocupantesPorModalidad(ocupantes).map((g) => g.texto).join(' · ')

/** Para la lista de «Ver ocupantes»: en el orden de los grupos y, dentro, por apellido. */
export const ordenarOcupantes = (ocupantes: OcupanteDelPuesto[]) =>
  [...ocupantes].sort((a, b) => posicion(a) - posicion(b) || (a.nombre ?? '').localeCompare(b.nombre ?? '', 'es'))

/** Si llena una de las plazas del puesto. El reemplazo de un ausente no la llena. */
export function plazaDelOcupante(o: OcupanteDelPuesto): string {
  if (o.es_reemplazo) return 'En reemplazo'
  return o.ocupa_plaza ? 'Ocupa una plaza' : 'No ocupa plaza'
}
