// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { AxiosError, type AxiosResponse } from 'axios'
import { theme } from '@/config/mantine.theme'
import type { AvanceEstudiante } from '../services/enlaceEstudianteService'
import { AvanceEstudianteView } from './AvanceEstudianteView'

/*
| Lo que abre el enlace personal del estudiante (docs/diseno-pasantias.md,
| 9.1): su práctica, la asistencia confirmada mes a mes y, al cerrar, su
| certificado o su constancia. Un enlace anulado o cambiado no abre.
*/

let respuesta: { data?: AvanceEstudiante; isLoading: boolean; error: unknown }
const descargar = vi.fn()

vi.mock('../hooks/useEnlaceEstudiante', () => ({
  useAvanceEstudiante: () => respuesta,
  useDescargarDocumentoEstudiante: () => ({ mutate: descargar, isPending: false }),
}))

const sinCifras = { horas: null, dias_asistidos: null, faltas_justificadas: null, faltas_injustificadas: null }

const EN_CURSO: AvanceEstudiante = {
  nombre_completo: 'Quiñónez Cortez María José',
  modalidad: 'Práctica preprofesional laboral',
  institucion: 'Universidad Técnica de Prueba',
  carrera: 'Ingeniería en Sistemas',
  nivel: 'Octavo semestre',
  unidad: 'Dirección de Planificación',
  tutor: 'Tutora Ana',
  desde: '2026-12-07',
  hasta: '2027-02-26',
  horario: 'De lunes a viernes, de 08:00 a 14:00',
  situacion: 'en_curso',
  situacion_etiqueta: 'En curso',
  horas: 102,
  horas_requeridas: 240,
  porcentaje: 94.4,
  minimo: 80,
  meses_total: 3,
  meses_confirmados: 1,
  meses: [
    { mes: '2026-12', etiqueta: 'diciembre de 2026', estado: 'confirmado', horas: 102, dias_asistidos: 17, faltas_justificadas: 0, faltas_injustificadas: 1 },
    { mes: '2027-01', etiqueta: 'enero de 2027', estado: 'en_curso', ...sinCifras },
    { mes: '2027-02', etiqueta: 'febrero de 2027', estado: 'por_venir', ...sinCifras },
  ],
  documento: null,
  documento_por_emitir: null,
}

const montar = () => render(<MantineProvider theme={theme}><AvanceEstudianteView codigo={'a'.repeat(40)} /></MantineProvider>)

describe('AvanceEstudianteView', () => {
  it('en curso enseña la práctica, las horas confirmadas y cada mes', () => {
    respuesta = { data: EN_CURSO, isLoading: false, error: null }
    montar()

    expect(screen.getByText('Quiñónez Cortez María José')).toBeTruthy()
    expect(screen.getByText('Tutora Ana')).toBeTruthy()
    expect(screen.getByText('102 de 240')).toBeTruthy()
    expect(screen.getByText('94.4 %')).toBeTruthy()
    expect(screen.getByText('1 de 3')).toBeTruthy()
    expect(screen.getByText('Diciembre de 2026')).toBeTruthy()
    expect(screen.getByText('102 horas')).toBeTruthy()
    expect(screen.getByText('Por venir')).toBeTruthy()
    expect(screen.getByText(/aquí podrá descargar su certificado/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Descargar' })).toBeNull()
  })

  it('al cerrar descarga la constancia emitida', () => {
    respuesta = {
      data: {
        ...EN_CURSO, situacion: 'terminada', situacion_etiqueta: 'Terminada antes de tiempo',
        documento: { tipo: 'constancia', titulo: 'Constancia de horas cumplidas', codigo: 'PP-QRUK-RB64-Q0UT', emitido_en: '2027-01-20' },
      },
      isLoading: false,
      error: null,
    }
    montar()

    expect(screen.getByText('Constancia de horas cumplidas')).toBeTruthy()
    expect(screen.getByText('PP-QRUK-RB64-Q0UT')).toBeTruthy()
    expect(screen.getByText(/^Emitida el/)).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Descargar' }))
    expect(descargar).toHaveBeenCalledOnce()
  })

  it('cerrada sin emitir, avisa que está por emitirse', () => {
    respuesta = {
      data: { ...EN_CURSO, situacion: 'finalizada', situacion_etiqueta: 'Finalizada', documento_por_emitir: 'Certificado de culminación' },
      isLoading: false,
      error: null,
    }
    montar()

    expect(screen.getByText('Su documento está por emitirse')).toBeTruthy()
    expect(screen.getByText(/«Certificado de culminación»/)).toBeTruthy()
  })

  it('un enlace que no abre lo dice, y un 429 no se confunde con eso', () => {
    const fallo = (status: number) => new AxiosError('fallo', String(status), undefined, undefined, { status } as AxiosResponse)

    respuesta = { isLoading: false, error: fallo(404) }
    const { unmount } = montar()
    expect(screen.getByText('Este enlace no abre')).toBeTruthy()
    unmount()

    respuesta = { isLoading: false, error: fallo(429) }
    montar()
    expect(screen.queryByText('Este enlace no abre')).toBeNull()
    expect(screen.getByText(/demasiadas consultas/)).toBeTruthy()
  })
})
