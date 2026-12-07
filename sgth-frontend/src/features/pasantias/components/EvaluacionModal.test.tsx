// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, within } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { DatosEvaluacion } from '../services/tiposPasantia'
import { EvaluacionModal } from './EvaluacionModal'

/*
| La evaluación final del tutor (docs/diseno-pasantias.md, 6.6): siete
| criterios de 1 a 5, y el total sobre 100 a la vista mientras se califica.
| Revisión del #768 (2026-12-07): el modal no tenía pruebas.
*/

const guardar = vi.fn(() => Promise.resolve())

vi.mock('../hooks/useCierre', () => ({
  useGuardarEvaluacion: () => ({ mutateAsync: guardar, isPending: false }),
}))

const CRITERIOS = [
  { clave: 'puntualidad', etiqueta: 'Puntualidad y asistencia' },
  { clave: 'responsabilidad', etiqueta: 'Responsabilidad' },
  { clave: 'conocimientos', etiqueta: 'Conocimientos aplicados' },
  { clave: 'calidad', etiqueta: 'Calidad del trabajo' },
  { clave: 'iniciativa', etiqueta: 'Iniciativa' },
  { clave: 'equipo', etiqueta: 'Trabajo en equipo' },
  { clave: 'trato', etiqueta: 'Trato con compañeros y usuarios' },
]

const VALORES = [5, 5, 4, 5, 4, 5, 5]

function datos(conEvaluacion: boolean): DatosEvaluacion {
  return {
    evaluacion: conEvaluacion
      ? {
          criterios: CRITERIOS.map((c, i) => ({ ...c, valor: VALORES[i] })),
          puntaje: 94.3,
          resultado: 'favorable',
          resultado_etiqueta: 'Favorable',
          fortalezas: 'Ordenada y puntual.',
          por_mejorar: null,
          evaluador: 'Tutora Ana',
          evaluado_en: '2027-02-16T10:00:00-05:00',
        }
      : null,
    criterios: CRITERIOS,
    abre_el: '2027-02-16',
    habilitada: true,
    editable: true,
  }
}

const pintar = (conEvaluacion: boolean) =>
  render(
    <MantineProvider theme={theme} env="test">
      <EvaluacionModal pasantiaId={7} datos={datos(conEvaluacion)} onClose={() => {}} />
    </MantineProvider>,
  )

/** Elige la nota de un criterio en su control segmentado. */
const calificar = (criterio: string, nota: string) =>
  fireEvent.click(within(screen.getByRole('radiogroup', { name: criterio })).getByLabelText(nota))

// Entre llaves: lo que devuelve `beforeEach`, Vitest lo llama al terminar la
// prueba, y `mockClear()` devuelve el propio simulado (revisión del #764).
beforeEach(() => {
  guardar.mockClear()
})

describe('EvaluacionModal', () => {
  it('el puntaje sobre 100 se ve y cambia mientras se califica', () => {
    pintar(true)
    // 33 de 35 puntos.
    expect(screen.getByText('Puntaje: 94.3 sobre 100')).toBeTruthy()

    calificar('Iniciativa', '5')
    // 34 de 35.
    expect(screen.getByText('Puntaje: 97.1 sobre 100')).toBeTruthy()
  })

  it('no guarda mientras falte calificar algún criterio', async () => {
    pintar(false)
    expect(screen.getByText('Puntaje: califique todos los criterios')).toBeTruthy()

    calificar('Puntualidad y asistencia', '5')
    fireEvent.click(screen.getByRole('button', { name: 'Guardar la evaluación' }))
    expect(await screen.findByText('Elija el resultado')).toBeTruthy()

    // Con el resultado elegido, todavía faltan seis criterios.
    fireEvent.click(screen.getByLabelText('Favorable'))
    fireEvent.click(screen.getByRole('button', { name: 'Guardar la evaluación' }))
    expect(await screen.findByText('Califique todos los criterios.')).toBeTruthy()
    expect(guardar).not.toHaveBeenCalled()
  })
})
