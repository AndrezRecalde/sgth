// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { PasantiaPortal, ResumenAsistencia } from '../services/tiposPasantia'
import { getColumnasPasantiasPortal } from './portal.columns'

/*
| Las pasantías del Portal: «Mis pasantes» del tutor y los estudiantes de «Mi
| equipo» (docs/diseno-pasantias.md, 6.5 y 6.12). Segunda revisión del #764
| (2026-12-08):
| - una terminada enseña el día que se fue, como su ficha;
| - el tutor que dejó la institución se marca, para que el jefe designe a otro.
*/

const RESUMEN: ResumenAsistencia = {
  horas: 108, horas_requeridas: 240, dias_programados: 18, dias_asistidos: 18, faltas_justificadas: 0,
  faltas_injustificadas: 0, porcentaje: 100, minimo: 80, alcanza_minimo: true, meses_total: 3,
  meses_confirmados: 1, meses_pendientes: 0,
}

function pasantia(cambios: Partial<PasantiaPortal> = {}): PasantiaPortal {
  return {
    id: 7, estudiante: 'Quiñónez Cortez María José', modalidad_etiqueta: 'Práctica preprofesional laboral',
    institucion: 'UTP', carrera: 'Ingeniería en Sistemas', unidad: 'Dirección de Planificación',
    tutor_servidor_id: 3, tutor: 'Analista Ana', tutor_sin_vinculo: false,
    fecha_inicio: '2026-12-07', fecha_fin_prevista: '2027-02-26', fecha_fin_real: null,
    dias_jornada: [1, 2, 3, 4, 5], hora_entrada: '08:00', hora_salida: '14:00',
    situacion: 'en_curso', situacion_etiqueta: 'En curso', avance: RESUMEN, evaluacion_pendiente: false,
    ...cambios,
  }
}

/** Pinta la celda de una columna, como la tabla. */
function celda(accessor: string, p: PasantiaPortal, conTutor = false) {
  const columnas = getColumnasPasantiasPortal(conTutor ? { onDesignar: () => {} } : {})
  const columna = columnas.find((c) => c.accessor === accessor)

  return render(<MantineProvider theme={theme} env="test">{columna?.render?.(p, 0)}</MantineProvider>)
}

describe('las columnas del Portal', () => {
  it('el período de una terminada acaba el día que se fue', () => {
    const { unmount } = celda('fecha_inicio', pasantia())
    expect(screen.getByText('07/12/2026 – 26/02/2027')).toBeTruthy()
    unmount()

    celda('fecha_inicio', pasantia({ situacion: 'terminada', situacion_etiqueta: 'Terminada antes de tiempo', fecha_fin_real: '2026-12-18' }))
    expect(screen.getByText('07/12/2026 – 18/12/2026')).toBeTruthy()
  })

  it('en «Mi equipo», el tutor que dejó la institución se marca', () => {
    const { unmount } = celda('tutor', pasantia(), true)
    expect(screen.getByText('Analista Ana')).toBeTruthy()
    unmount()

    celda('tutor', pasantia({ tutor_sin_vinculo: true }), true)
    expect(screen.getByText('Analista Ana (sin vínculo)')).toBeTruthy()
  })
})
