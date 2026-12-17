// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import { PermisosView } from './PermisosView'

/*
| «Certificados médicos por aprobar», del Inicio de Talento Humano, llega con
| `?pestana=certificados` (docs/diseno-inicio-talento-humano.md, PR 3).
*/

const permisos = vi.hoisted(() => ({ apruebaCertificados: true }))

vi.mock('@/hooks/useAuth', () => ({
  useAuth: () => ({ hasPermiso: (p: string) => p === 'aprobar-permiso-sirha7' && permisos.apruebaCertificados }),
}))
vi.mock('@/features/asistencia/components/PermisosTab', () => ({ PermisosTab: () => <p>Lista de permisos</p> }))
vi.mock('@/features/asistencia/components/CertificadosTab', () => ({ CertificadosTab: () => null }))

const pintar = (pestana?: string) =>
  render(<MantineProvider theme={theme} env="test"><PermisosView pestana={pestana} /></MantineProvider>)

const activa = () => screen.getAllByRole('tab').find((t) => t.getAttribute('aria-selected') === 'true')?.textContent

describe('la pestaña de Permisos desde la URL', () => {
  it('?pestana=certificados abre los certificados médicos', () => {
    permisos.apruebaCertificados = true
    pintar('certificados')

    expect(activa()).toBe('Certificados médicos')
  })

  it('sin pestaña, o con otra, abre los permisos', () => {
    permisos.apruebaCertificados = true
    pintar('otra')

    expect(activa()).toBe('Permisos')
  })

  it('quien no aprueba certificados ve solo la lista de permisos, sin pestañas', () => {
    permisos.apruebaCertificados = false
    pintar('certificados')

    expect(screen.queryAllByRole('tab')).toHaveLength(0)
    expect(screen.getByText('Lista de permisos')).toBeTruthy()
  })
})
