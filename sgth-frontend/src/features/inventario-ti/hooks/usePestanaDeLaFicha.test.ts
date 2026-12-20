// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { renderHook } from '@testing-library/react'
import { esPestanaDeLaFicha, usePestanaDeLaFicha } from './usePestanaDeLaFicha'

/*
| La pestaña de la ficha del equipo en la dirección: al abrir un ticket o un
| préstamo desde el Historial y volver con «Atrás», la ficha abre en el
| Historial y no otra vez en «Datos».
*/

const direccion = { pathname: '/tic/inventario/equipos/748', consulta: '' }

vi.mock('next/navigation', () => ({
  usePathname: () => direccion.pathname,
  useSearchParams: () => new URLSearchParams(direccion.consulta),
}))

let reemplazar: ReturnType<typeof vi.spyOn>

beforeEach(() => {
  direccion.consulta = ''
  reemplazar = vi.spyOn(window.history, 'replaceState')
})

afterEach(() => {
  reemplazar.mockRestore()
})

const pestanaCon = (consulta: string) => {
  direccion.consulta = consulta
  return renderHook(() => usePestanaDeLaFicha()).result.current
}

describe('la pestaña que abre la ficha', () => {
  it('sin nada en la dirección, abre en «Datos»', () => {
    expect(pestanaCon('')[0]).toBe('datos')
  })

  it('abre en la pestaña que dice la dirección', () => {
    expect(pestanaCon('pestana=historial')[0]).toBe('historial')
    expect(pestanaCon('pestana=consumibles')[0]).toBe('consumibles')
  })

  it('una pestaña que la ficha no tiene abre en «Datos»', () => {
    expect(pestanaCon('pestana=bajas')[0]).toBe('datos')
    expect(esPestanaDeLaFicha('toString')).toBe(false)
    expect(esPestanaDeLaFicha(null)).toBe(false)
  })
})

describe('al cambiar de pestaña', () => {
  it('la escribe en la dirección sin agregar otra entrada al historial', () => {
    const pushState = vi.spyOn(window.history, 'pushState')
    const [, cambiar] = pestanaCon('')

    cambiar('historial')

    expect(reemplazar).toHaveBeenCalledWith(null, '', '/tic/inventario/equipos/748?pestana=historial')
    expect(pushState).not.toHaveBeenCalled()
    pushState.mockRestore()
  })

  it('conserva lo demás que traiga la dirección', () => {
    const [, cambiar] = pestanaCon('desde=listado&pestana=historial')

    cambiar('componentes')

    expect(reemplazar).toHaveBeenCalledWith(null, '', '/tic/inventario/equipos/748?desde=listado&pestana=componentes')
  })

  it('volver a «Datos» la quita de la dirección', () => {
    const [, cambiar] = pestanaCon('pestana=historial')

    cambiar('datos')

    expect(reemplazar).toHaveBeenCalledWith(null, '', '/tic/inventario/equipos/748')
  })

  it('no toca la dirección con la misma pestaña ni con una que no existe', () => {
    const [, cambiar] = pestanaCon('pestana=historial')

    cambiar('historial')
    cambiar(null)
    cambiar('bajas')

    expect(reemplazar).not.toHaveBeenCalled()
  })
})
