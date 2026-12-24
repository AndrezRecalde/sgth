// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { theme } from '@/config/mantine.theme'
import type { TramitesEnCurso } from '../services/feriadoService'
import { AvisoDeTramites } from './AvisoDeTramites'

/*
| El aviso antes de guardar un cambio del calendario de feriados
| (docs/diseno-feriados.md, sección 5): qué trámites ya tienen su fecha.
*/

const estado = vi.hoisted(() => ({
  tramites: undefined as TramitesEnCurso | undefined,
  pedidos: [] as [string, string | undefined][],
}))

vi.mock('../services/feriadoService', () => ({
  feriadoService: {
    tramitesEnCurso: (fecha: string, anterior?: string) => {
      estado.pedidos.push([fecha, anterior])
      return estado.tramites ? Promise.resolve(estado.tramites) : Promise.reject(new Error('sin red'))
    },
  },
}))

const NINGUNO: TramitesEnCurso = { permisos: 0, vacaciones: 0, ingresos: 0, sumarios: 0, tickets: 0 }

function pintar(props: Parameters<typeof AvisoDeTramites>[0]) {
  return render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MantineProvider theme={theme}><AvisoDeTramites {...props} /></MantineProvider>
    </QueryClientProvider>,
  )
}

describe('el aviso de trámites en curso', () => {
  beforeEach(() => {
    estado.tramites = undefined
    estado.pedidos = []
  })

  it('dice cuántos hay de cada uno, los permisos primero, y que se confirmen a tiempo', async () => {
    estado.tramites = { ...NINGUNO, tickets: 4, vacaciones: 1, permisos: 3 }
    pintar({ fecha: '2027-06-18' })

    const aviso = await screen.findByRole('alert')
    expect(aviso.textContent).toContain('Estos trámites ya tienen su fecha y no cambian:')
    expect(aviso.textContent).toContain('3 permisos pendientes, 1 solicitud de vacaciones autorizada, 4 tickets sin resolver.')
    expect(aviso.textContent).toContain('Confirme a tiempo los permisos')
    expect(estado.pedidos).toEqual([['2027-06-18', undefined]])
  })

  it('en singular cuando es uno solo', async () => {
    estado.tramites = { ...NINGUNO, permisos: 1 }
    pintar({ fecha: '2027-06-18', anterior: '2027-06-14' })

    const aviso = await screen.findByRole('alert')
    expect(aviso.textContent).toContain('Este trámite ya tiene su fecha y no cambia: 1 permiso pendiente.')
    expect(aviso.textContent).toContain('Confirme a tiempo el permiso: si vence, pasa a falta injustificada.')
    expect(estado.pedidos).toEqual([['2027-06-18', '2027-06-14']])
  })

  it('al quitar un día no apura los permisos: a nadie se le acorta el plazo', async () => {
    estado.tramites = { ...NINGUNO, permisos: 2 }
    pintar({ fecha: '2027-06-18', vuelveAContar: true })

    const aviso = await screen.findByRole('alert')
    expect(aviso.textContent).toContain('2 permisos pendientes.')
    expect(aviso.textContent).not.toContain('Confirme a tiempo')
  })

  it('sin trámites o sin fecha no dice nada', async () => {
    estado.tramites = NINGUNO
    pintar({ fecha: '2027-06-18' })
    await waitFor(() => expect(estado.pedidos).toHaveLength(1))
    expect(screen.queryByRole('alert')).toBeNull()

    pintar({ fecha: '' })
    expect(estado.pedidos).toHaveLength(1)
  })

  it('si no se pudo comprobar, lo dice y no impide guardar', async () => {
    pintar({ fecha: '2027-06-18' })

    expect(await screen.findByText(/No se pudo comprobar si hay trámites en curso/)).toBeTruthy()
  })
})
