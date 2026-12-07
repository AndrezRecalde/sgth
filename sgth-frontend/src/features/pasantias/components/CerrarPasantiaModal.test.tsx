// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { Pasantia, RevisionCierre } from '../services/tiposPasantia'
import { CerrarPasantiaModal } from './CerrarPasantiaModal'

/*
| Cerrar la pasantía en su fin (docs/diseno-pasantias.md, 6.7): antes enseña
| lo que lo impide y lo que conviene saber. Revisión del #768 (2026-12-07):
| el modal no tenía pruebas.
*/

const estado = vi.hoisted(() => ({ revision: undefined as RevisionCierre | undefined }))

vi.mock('../hooks/useCierre', () => ({
  useRevisionCierre: () => ({ data: estado.revision, isLoading: false, error: null, refetch: () => {} }),
  useCerrarPasantia: () => ({ mutateAsync: vi.fn(), isPending: false }),
}))

const RESUMEN = {
  horas: 354, horas_requeridas: 240, dias_programados: 59, dias_asistidos: 59, faltas_justificadas: 0,
  faltas_injustificadas: 0, porcentaje: 100, minimo: 80, alcanza_minimo: true, meses_total: 3,
  meses_confirmados: 3, meses_pendientes: 0,
}

function revision(cambios: Partial<RevisionCierre> = {}): RevisionCierre {
  return { puede_cerrar: true, bloqueos: [], avisos: [], documento: 'certificado', resumen: RESUMEN, ...cambios }
}

const pintar = () =>
  render(
    <MantineProvider theme={theme} env="test">
      <CerrarPasantiaModal pasantia={{ id: 7 } as Pasantia} onClose={() => {}} />
    </MantineProvider>,
  )

const botonCerrar = () => screen.getByRole('button', { name: 'Cerrar la pasantía' })

beforeEach(() => {
  estado.revision = undefined
})

describe('CerrarPasantiaModal', () => {
  it('con algo que lo impide, lo lista y no deja cerrar', () => {
    estado.revision = revision({
      puede_cerrar: false,
      bloqueos: ['Falta la evaluación final del tutor.', 'Falta confirmar la asistencia de febrero de 2027.'],
    })
    pintar()

    expect(screen.getByText('Todavía no se puede cerrar')).toBeTruthy()
    expect(screen.getByText('Falta la evaluación final del tutor.')).toBeTruthy()
    expect(screen.queryByText('Lista para cerrar')).toBeNull()
    expect(botonCerrar().hasAttribute('disabled')).toBe(true)
  })

  it('en orden, dice qué se entregará y deja cerrar', () => {
    estado.revision = revision({ avisos: ['Falta el formato de evaluación de la institución educativa, escaneado.'] })
    pintar()

    expect(screen.getByText('Lista para cerrar')).toBeTruthy()
    expect(screen.getByText(/Se entregará el certificado de culminación/)).toBeTruthy()
    expect(screen.getByText('Falta el formato de evaluación de la institución educativa, escaneado.')).toBeTruthy()
    expect(botonCerrar().hasAttribute('disabled')).toBe(false)
  })

  it('con menos del 80 %, anuncia la constancia de horas', () => {
    estado.revision = revision({ documento: 'constancia', resumen: { ...RESUMEN, porcentaje: 64.4, alcanza_minimo: false } })
    pintar()

    expect(screen.getByText(/Se entregará la constancia de horas cumplidas/)).toBeTruthy()
  })
})
