'use client'

import { usePathname, useSearchParams } from 'next/navigation'

export const PESTANAS_DE_LA_FICHA = ['datos', 'historial', 'componentes', 'consumibles'] as const

export type PestanaDeLaFicha = (typeof PESTANAS_DE_LA_FICHA)[number]

/** La que abre la ficha cuando la dirección no dice otra; no se escribe en ella. */
const PRIMERA: PestanaDeLaFicha = 'datos'

export const esPestanaDeLaFicha = (valor: string | null | undefined): valor is PestanaDeLaFicha =>
  PESTANAS_DE_LA_FICHA.some((p) => p === valor)

/**
 * La pestaña de la ficha del equipo vive en la dirección (`?pestana=historial`),
 * no en un `useState`. Desde el Historial se abren los tickets y los préstamos
 * del equipo (D15), y al volver con «Atrás» la ficha tiene que abrir donde se
 * estaba, no otra vez en «Datos».
 *
 * Cambiar de pestaña reemplaza la entrada del historial del navegador en vez
 * de agregar otra: «Atrás» sigue llevando a la pantalla de antes, no a la
 * pestaña de antes. Next integra `replaceState` con `useSearchParams`, así que
 * no vuelve a pedir la página al servidor.
 */
export function usePestanaDeLaFicha(): [PestanaDeLaFicha, (pestana: string | null) => void] {
  const pathname = usePathname()
  const params = useSearchParams()
  const enLaDireccion = params.get('pestana')
  const pestana = esPestanaDeLaFicha(enLaDireccion) ? enLaDireccion : PRIMERA

  const cambiar = (nueva: string | null) => {
    if (!esPestanaDeLaFicha(nueva) || nueva === pestana) return

    const siguiente = new URLSearchParams(params.toString())
    if (nueva === PRIMERA) siguiente.delete('pestana')
    else siguiente.set('pestana', nueva)

    const consulta = siguiente.toString()
    window.history.replaceState(null, '', consulta ? `${pathname}?${consulta}` : pathname)
  }

  return [pestana, cambiar]
}
