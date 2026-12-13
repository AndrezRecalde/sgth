// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import permisosPorRol from '@/test/permisos-por-rol.json'
import { theme } from '@/config/mantine.theme'
import { ROUTES } from '@/config/routes'
import { useAuthStore } from '@/store/auth.store'
import { PantallaSinAcceso, RequierePermiso } from './RequierePermiso'

/*
| Las pantallas de alta o edición que heredan del menú la guarda de su listado
| (docs/plan-roles-y-accesos.md, PR 14): el auditor consulta el inventario y
| abría «Registrar equipo» por la dirección.
*/

const navegacion = vi.hoisted(() => ({ pathname: '/tic/inventario/equipos/nuevo' }))
vi.mock('next/navigation', () => ({ usePathname: () => navegacion.pathname }))

vi.mock('next/link', () => ({
  default: ({ href, children, ...resto }: { href: string; children: React.ReactNode }) => (
    <a href={href} {...resto}>{children}</a>
  ),
}))

type Rol = keyof typeof permisosPorRol

function abrirComo(rol: Rol, permiso: string | string[]) {
  useAuthStore.setState({
    isAuthenticated: true,
    usuario: { id: 1, email: `prueba.${rol}@gadpe.test`, roles: [rol], permisos: permisosPorRol[rol] },
  })

  return render(
    <MantineProvider theme={theme}>
      <RequierePermiso permiso={permiso} volverA={ROUTES.TIC.EQUIPOS}>
        <p>Formulario de alta</p>
      </RequierePermiso>
    </MantineProvider>,
  )
}

describe('RequierePermiso', () => {
  it('pinta la pantalla a quien tiene el permiso', () => {
    abrirComo('jefe-tic', 'gestionar-inventario-ti')

    expect(screen.getByText('Formulario de alta')).toBeTruthy()
  })

  it('el técnico ya no da de alta equipos (2026-12-12): el control es del jefe y el coordinador', () => {
    abrirComo('tecnico-dtic', 'gestionar-inventario-ti')

    expect(screen.queryByText('Formulario de alta')).toBeNull()
  })

  it('con varios permisos basta uno: el técnico entrega consumibles con el de campo', () => {
    abrirComo('tecnico-dtic', ['gestionar-inventario-ti', 'operar-inventario-ti'])

    expect(screen.getByText('Formulario de alta')).toBeTruthy()
  })

  it('a quien solo consulta le dice que no tiene acceso y lo devuelve al listado', () => {
    abrirComo('auditor', 'gestionar-inventario-ti')

    expect(screen.queryByText('Formulario de alta')).toBeNull()
    expect(screen.getByText('No tiene acceso a esta pantalla')).toBeTruthy()
    expect(screen.getByRole('link', { name: 'Volver al listado' }).getAttribute('href')).toBe(ROUTES.TIC.EQUIPOS)
  })

  it('el auditor sigue las lecturas de los comunicados, pero no redacta', () => {
    abrirComo('auditor', 'redactar-comunicados')

    expect(screen.queryByText('Formulario de alta')).toBeNull()
  })
})

/*
| A quién se pide el acceso: en Tecnologías los permisos los da TI desde
| Usuarios, y la pantalla mandaba a pedirlos a Talento Humano (2026-12-13).
*/
describe('PantallaSinAcceso · a quién se pide el acceso', () => {
  const abrir = (pathname: string) => {
    navegacion.pathname = pathname
    return render(<MantineProvider theme={theme}><PantallaSinAcceso volverA="/" /></MantineProvider>)
  }

  it('en Tecnologías, a la Dirección de TI', () => {
    abrir('/tic/prestamos')

    expect(screen.getByText(/solicítela a la Dirección de TI\./)).toBeTruthy()
    expect(screen.queryByText(/Talento Humano/)).toBeNull()
  })

  it('en los demás subsistemas, a Talento Humano', () => {
    abrir('/sgth/expediente')

    expect(screen.getByText(/solicítela a Talento Humano\./)).toBeTruthy()
  })
})
