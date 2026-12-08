// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { PasantiaPortal } from '../services/tiposPasantia'
import { EquipoEstudiantesTab } from './EquipoEstudiantesTab'

/*
| «Mi equipo › Estudiantes» (docs/diseno-pasantias.md, 6.4 y 6.12). Revisión
| del #764 (2026-12-07): el jefe ve la asistencia de sus estudiantes, como le
| permite `PasantiaPolicy::verAsistencia`; antes la fila no abría nada.
*/

const RESUMEN = {
  horas: 108, horas_requeridas: 240, dias_programados: 18, dias_asistidos: 18, faltas_justificadas: 0,
  faltas_injustificadas: 0, porcentaje: 100, minimo: 80, alcanza_minimo: true, meses_total: 3,
  meses_confirmados: 1, meses_pendientes: 0,
}

const ESTUDIANTE: PasantiaPortal = {
  id: 7, estudiante: 'Quiñónez Cortez María José', modalidad_etiqueta: 'Práctica preprofesional laboral',
  institucion: 'UTP', carrera: 'Ingeniería en Sistemas', unidad: 'Dirección de Planificación',
  tutor_servidor_id: 3, tutor: 'Jefe Ana', tutor_sin_vinculo: false, fecha_inicio: '2026-12-07', fecha_fin_prevista: '2027-02-26',
  fecha_fin_real: null, dias_jornada: [1, 2, 3, 4, 5], hora_entrada: '08:00', hora_salida: '14:00',
  situacion: 'en_curso', situacion_etiqueta: 'En curso', avance: RESUMEN, evaluacion_pendiente: false,
}

vi.mock('../hooks/useSeguimiento', () => ({
  useEstudiantesDelEquipo: () => ({ data: [ESTUDIANTE], isLoading: false, error: null, refetch: () => {} }),
  useTutoresDelEquipo: () => ({ data: [], isLoading: false }),
  useDesignarTutorDelEquipo: () => ({ mutateAsync: () => Promise.resolve(), isPending: false }),
}))

// La asistencia se prueba aparte: aquí basta saber de quién es.
vi.mock('./AsistenciaMensual', () => ({
  AsistenciaMensual: ({ pasantiaId }: { pasantiaId: number }) => <p>Asistencia de la pasantía {pasantiaId}</p>,
}))

// mantine-datatable no pinta sus filas en jsdom: una fila por registro, que
// llama a `onRowClick` como la tabla.
vi.mock('@/components/ui', async (original) => ({
  ...(await original<typeof import('@/components/ui')>()),
  SgthTable: ({ records, onRowClick }: { records: PasantiaPortal[]; onRowClick?: (fila: { record: PasantiaPortal }) => void }) => (
    <ul>{records.map((r) => <li key={r.id}><button type="button" onClick={() => onRowClick?.({ record: r })}>{r.estudiante}</button></li>)}</ul>
  ),
}))

describe('EquipoEstudiantesTab', () => {
  it('la fila abre la asistencia del estudiante', async () => {
    render(<MantineProvider theme={theme} env="test"><EquipoEstudiantesTab /></MantineProvider>)
    expect(screen.queryByText('Asistencia de la pasantía 7')).toBeNull()

    fireEvent.click(screen.getByText('Quiñónez Cortez María José'))

    expect(await screen.findByText('Asistencia de la pasantía 7')).toBeTruthy()
    expect(screen.getByText('Quiñónez Cortez María José · Ingeniería en Sistemas')).toBeTruthy()
  })
})
