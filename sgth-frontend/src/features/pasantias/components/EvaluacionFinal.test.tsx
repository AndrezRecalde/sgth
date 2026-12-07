// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { DatosEvaluacion } from '../services/tiposPasantia'
import { EvaluacionFinal } from './EvaluacionFinal'

/*
| La sección «Evaluación final» de la ficha y del Portal
| (docs/diseno-pasantias.md, 6.6). Revisión del #768 (2026-12-07): en el
| Portal no recibía si la pasantía sigue registrada, y a una terminada sin
| evaluación le decía «Se registra desde el…».
*/

const estado = vi.hoisted(() => ({ datos: undefined as DatosEvaluacion | undefined }))

vi.mock('../hooks/useCierre', () => ({
  useEvaluacion: () => ({ data: estado.datos, isLoading: false, error: null, refetch: () => {} }),
  useDescargarInforme: () => ({ mutate: () => {}, isPending: false }),
}))

// El modal guarda contra la API; aquí no se abre.
vi.mock('./EvaluacionModal', () => ({ EvaluacionModal: () => null }))

function datos(cambios: Partial<DatosEvaluacion> = {}): DatosEvaluacion {
  return {
    evaluacion: null,
    criterios: [{ clave: 'puntualidad', etiqueta: 'Puntualidad y asistencia' }],
    abre_el: '2027-02-16',
    habilitada: false,
    editable: false,
    ...cambios,
  }
}

const pintar = (registrada?: boolean) =>
  render(
    <MantineProvider theme={theme} env="test">
      <EvaluacionFinal pasantiaId={7} registrada={registrada} />
    </MantineProvider>,
  )

beforeEach(() => {
  estado.datos = undefined
})

describe('EvaluacionFinal', () => {
  it('registrada y antes de tiempo, dice desde cuándo se registra', () => {
    estado.datos = datos()
    pintar()

    expect(screen.getByText('Se registra desde el 16/02/2027, diez días antes del fin.')).toBeTruthy()
    expect(screen.queryByRole('button')).toBeNull()
  })

  it('terminada o cerrada sin evaluación, dice que no se registró', () => {
    estado.datos = datos()
    pintar(false)

    expect(screen.getByText('No se registró.')).toBeTruthy()
  })

  it('habilitada y con permiso, ofrece registrarla', () => {
    estado.datos = datos({ habilitada: true, editable: true })
    pintar()

    expect(screen.getByText('Todavía no se registra.')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Registrar la evaluación' })).toBeTruthy()
  })

  it('registrada, la enseña con su informe, y sin permiso no ofrece corregirla', () => {
    estado.datos = datos({
      habilitada: true,
      evaluacion: {
        criterios: [{ clave: 'puntualidad', etiqueta: 'Puntualidad y asistencia', valor: 5 }],
        puntaje: 94.3, resultado: 'favorable', resultado_etiqueta: 'Favorable', fortalezas: null, por_mejorar: null,
        evaluador: 'Tutora Ana', evaluado_en: '2027-02-16T10:00:00-05:00',
      },
    })
    pintar()

    expect(screen.getByText('94.3 sobre 100')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Informe final' })).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Corregir la evaluación' })).toBeNull()
  })
})
