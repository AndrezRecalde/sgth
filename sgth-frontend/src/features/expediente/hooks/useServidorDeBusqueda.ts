'use client'

import { useQuery } from '@tanstack/react-query'
import { servidorService } from '../services/servidorService'

/**
 * El servidor elegido en `BuscarServidorSelect`, resuelto por su id.
 *
 * Vive aquí, y no dentro del selector, para que una pantalla pueda quedarse
 * con **el id** en vez de con una copia del objeto. Guardar la copia hacía que
 * los datos del vínculo —si lo tiene, con qué nombramiento— se congelaran en
 * el momento de elegirlo: anulada una cesación, que devuelve el vínculo, el
 * formulario seguía ofreciendo solo «Ingreso», como si el servidor no tuviera
 * ninguno, hasta recargar la página entera (hallazgo N11).
 *
 * La clave no es la de la ficha del expediente (`['expediente', 'servidor',
 * id]`): este servidor viene recortado, y sembrarlo allí dejaría la ficha sin
 * sus datos.
 *
 * `staleTime: Infinity` porque no cambia por su cuenta; lo que lo cambia es
 * una acción de personal, y esa invalida la clave al registrarse o anularse.
 */
export function useServidorDeBusqueda(id: number | null | undefined) {
  return useQuery({
    queryKey: ['expediente', 'servidor', 'buscar', id ?? null],
    queryFn: () => servidorService.buscarPorId(Number(id)),
    enabled: !!id,
    staleTime: Infinity,
  })
}

/**
 * La identificación, el contacto y lo de la cabecera del servidor, sin la
 * remuneración ni el resto de la ficha: «Familia y condición», para Trabajo
 * Social.
 */
export function useDatosPersonalesServidor(id: number | null | undefined) {
  return useQuery({
    queryKey: ['expediente', 'servidor', 'datos-personales', id ?? null],
    queryFn: () => servidorService.datosPersonales(Number(id)),
    enabled: !!id,
  })
}

/**
 * Los servidores que coinciden con lo escrito, para `BuscarServidorSelect`. Con
 * menos de dos caracteres no se pregunta: devolvería media institución. La
 * consulta vivía dentro del componente (regla 08: la pantalla no llama al API).
 */
export function useBuscarServidores(termino: string) {
  return useQuery({
    queryKey: ['expediente', 'servidores', 'buscar', termino],
    queryFn: () => servidorService.buscar(termino),
    enabled: termino.length >= 2,
  })
}
