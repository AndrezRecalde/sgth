import type { DeclaracionPorPresentar, ResumenDeDeclaraciones, TipoDeclaracion } from '@/types/api'

const plano = (texto: string) => texto.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()

/** Las que coinciden por nombre o cédula. Cada palabra tiene que estar en alguno de los dos. */
export function buscarPorPresentar(filas: DeclaracionPorPresentar[], buscar: string): DeclaracionPorPresentar[] {
  const palabras = plano(buscar).split(/\s+/).filter(Boolean)

  return filas.filter(({ servidor }) => {
    const donde = plano(`${servidor.nombre} ${servidor.cedula}`)
    return palabras.every((p) => donde.includes(p))
  })
}

/** Cuántas faltan de cada tipo. */
export function resumenPorPresentar(filas: DeclaracionPorPresentar[]): ResumenDeDeclaraciones {
  const de = (tipo: TipoDeclaracion) => filas.filter((f) => f.tipo_declaracion === tipo).length

  return {
    total: filas.length,
    inicio_gestion: de('inicio_gestion'),
    periodica: de('periodica'),
    fin_gestion: de('fin_gestion'),
  }
}
