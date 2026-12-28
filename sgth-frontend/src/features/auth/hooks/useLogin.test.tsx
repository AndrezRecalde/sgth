// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { act, renderHook, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { useLogin } from './useLogin'

const { login, push, avisos } = vi.hoisted(() => ({
  login:  vi.fn(),
  push:   vi.fn(),
  // Los avisos en pantalla, por su id, como los lleva Mantine.
  avisos: new Map<string, string>(),
}))

vi.mock('../services/authService', () => ({ authService: { login } }))
vi.mock('next/navigation', () => ({ useRouter: () => ({ push }) }))
vi.mock('@/hooks/useAuth', () => ({ useAuth: () => ({ setAuth: vi.fn() }) }))
vi.mock('@mantine/notifications', () => ({
  notifications: {
    // Mantine ignora un aviso cuyo id ya está en pantalla.
    show: ({ id, message }: { id: string; message: string }) => {
      if (!avisos.has(id)) avisos.set(id, message)
    },
    hide: (id: string) => { avisos.delete(id) },
  },
}))

/*
| El error no se cierra solo, y el del ingreso seguía en pantalla después de
| entrar bien: el Portal se abría con un «No se pudo iniciar sesión» encima.
*/

const CREDENCIALES = { usuario: 'prueba.servidor', contrasena: 'cualquiera' }

const montar = () => {
  const cliente = new QueryClient()
  return renderHook(() => useLogin(), {
    wrapper: ({ children }) => <QueryClientProvider client={cliente}>{children}</QueryClientProvider>,
  })
}

const enPantalla = () => [...avisos.values()]

describe('useLogin · el aviso del ingreso fallido', () => {
  beforeEach(() => {
    login.mockReset()
    push.mockReset()
    avisos.clear()
  })

  it('se retira al entrar bien', async () => {
    login.mockRejectedValueOnce(new Error('Credenciales incorrectas'))
    login.mockResolvedValueOnce({ usuario: { id: 1 }, primer_login: false })
    const { result } = montar()

    act(() => result.current.mutate(CREDENCIALES))
    await waitFor(() => expect(enPantalla()).toHaveLength(1))

    act(() => result.current.mutate(CREDENCIALES))
    await waitFor(() => expect(push).toHaveBeenCalled())
    expect(enPantalla()).toEqual([])
  })

  it('un segundo fallo cambia el aviso, sin apilar otro', async () => {
    login.mockRejectedValueOnce(new Error('Credenciales incorrectas'))
    login.mockRejectedValueOnce(new Error('Demasiados intentos'))
    const { result } = montar()

    act(() => result.current.mutate(CREDENCIALES))
    await waitFor(() => expect(enPantalla()).toHaveLength(1))
    const primero = enPantalla()[0]

    act(() => result.current.mutate(CREDENCIALES))
    await waitFor(() => expect(login).toHaveBeenCalledTimes(2))
    await waitFor(() => expect(enPantalla()).toHaveLength(1))
    expect(enPantalla()[0]).not.toBe(primero)
  })
})
