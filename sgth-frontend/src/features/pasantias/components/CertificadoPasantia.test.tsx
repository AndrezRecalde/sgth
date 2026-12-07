// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { DatosCertificado, EmisionCertificado } from '../services/certificadoService'
import type { EstadoPasantia } from '../services/tiposPasantia'
import { CertificadoPasantia } from './CertificadoPasantia'

/*
| La sección «Certificado» de la ficha de una pasantía (diseño, 6.7): qué
| corresponde emitir, lo ya emitido y el botón para emitir.
|
| La revisión del #769 (2026-12-07) agregó que, sin nadie al frente de Talento
| Humano, no se emite: la sección lo dice y no ofrece el botón.
*/

const estado = vi.hoisted(() => ({ datos: undefined as DatosCertificado | undefined }))

vi.mock('../hooks/useCertificado', () => ({
  useCertificado: (_id: number, habilitado: boolean) => ({
    data: habilitado ? estado.datos : undefined,
    isLoading: false,
    error: null,
    refetch: () => {},
  }),
  useDescargarCertificado: () => ({ mutate: () => {} }),
}))

// El modal emite contra la API; aquí basta saber que se abrió.
vi.mock('./EmitirCertificadoModal', () => ({
  EmitirCertificadoModal: () => <p>Formulario de emisión</p>,
}))

const FIRMANTE = { nombre: 'Valencia Rosa', cargo: 'Director de Talento Humano', motivo: null }

const EMISION: EmisionCertificado = {
  id: 1,
  codigo: 'PP-7KQ2-M9XD-4TRA',
  tipo: 'certificado',
  titulo: 'Certificado de culminación',
  emitido_en: '2027-03-01T10:00:00-05:00',
  emitido_por: 'Pérez Luis',
  firmante_nombre: 'Valencia Rosa',
  firmante_cargo: 'Director de Talento Humano',
  horas: 354,
  url_verificacion: 'https://sgth.example/verificar/PP-7KQ2-M9XD-4TRA',
}

function datos(cambios: Partial<DatosCertificado> = {}): DatosCertificado {
  return {
    tipo: 'certificado',
    titulo: 'Certificado de culminación',
    motivo: 'Cumplió la pasantía con el 100 % de asistencia.',
    actividades_sugeridas: 'Levantamiento de procesos.',
    firmante: FIRMANTE,
    emisiones: [],
    ...cambios,
  }
}

function montar(estadoPasantia: EstadoPasantia = 'finalizada', puedeGestionar = true) {
  return render(
    <MantineProvider theme={theme}>
      <CertificadoPasantia pasantiaId={7} estado={estadoPasantia} puedeGestionar={puedeGestionar} />
    </MantineProvider>,
  )
}

beforeEach(() => {
  estado.datos = undefined
})

describe('CertificadoPasantia', () => {
  it('mientras está registrada no consulta ni ofrece nada', () => {
    estado.datos = datos()
    montar('registrada')

    expect(screen.getByText('Se emite cuando la pasantía se cierra o se termina antes de tiempo.')).toBeTruthy()
    expect(screen.queryByRole('button')).toBeNull()
  })

  it('ofrece emitir el certificado o la constancia según lo que corresponde', () => {
    estado.datos = datos()
    const { unmount } = montar()
    expect(screen.getByRole('button', { name: 'Emitir el certificado' })).toBeTruthy()
    unmount()

    estado.datos = datos({ tipo: 'constancia', titulo: 'Constancia de horas cumplidas' })
    montar('terminada')
    expect(screen.getByRole('button', { name: 'Emitir la constancia' })).toBeTruthy()
  })

  it('con algo ya emitido, lo lista y ofrece emitir de nuevo', () => {
    estado.datos = datos({ emisiones: [EMISION] })
    montar()

    expect(screen.getByText('Certificado de culminación · PP-7KQ2-M9XD-4TRA')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Emitir de nuevo' }))
    expect(screen.getByText('Formulario de emisión')).toBeTruthy()
  })

  it('sin nadie al frente de Talento Humano, lo dice y no ofrece emitir', () => {
    estado.datos = datos({
      firmante: { nombre: null, cargo: 'Director de Talento Humano', motivo: 'La unidad no tiene un puesto de jefatura ocupado.' },
    })
    montar()

    expect(screen.getByText('Hoy no hay quien firme por Talento Humano')).toBeTruthy()
    expect(screen.getByText(/La unidad no tiene un puesto de jefatura ocupado\./)).toBeTruthy()
    expect(screen.queryByRole('button', { name: /Emitir/ })).toBeNull()
  })

  it('quien solo consulta no ve el botón de emitir', () => {
    estado.datos = datos()
    montar('finalizada', false)

    expect(screen.queryByRole('button', { name: /Emitir/ })).toBeNull()
  })
})
