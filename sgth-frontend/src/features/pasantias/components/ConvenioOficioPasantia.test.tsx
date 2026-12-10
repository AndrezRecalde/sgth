// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { ConvenioYOficio } from '../services/convenioOficioService'
import { ConvenioOficioPasantia } from './ConvenioOficioPasantia'

/*
| El oficio de aceptación y el convenio individual en la ficha: el asunto y el
| texto para Quipux, el borrador y el convenio en PDF, y lo que les falta.
*/

let datos: ConvenioYOficio
const descargas = { convenio: vi.fn(), borradorOficio: vi.fn() }

vi.mock('../hooks/useConvenioOficio', () => ({
  useConvenioOficio: () => ({ data: datos, isLoading: false, error: null, refetch: vi.fn() }),
  useDescargarDocumentoGenerado: (_id: number, cual: 'convenio' | 'borradorOficio') => ({ mutate: descargas[cual], isPending: false }),
}))

const montar = () => render(<MantineProvider theme={theme}><ConvenioOficioPasantia pasantiaId={7} /></MantineProvider>)

const base = (): ConvenioYOficio => ({
  oficio: {
    asunto: 'Aceptación de las prácticas preprofesionales de Quiñónez Cortez María José',
    destinatario: { nombre: 'Carlos Mina', cargo: 'Decano', institucion: 'Universidad Técnica de Prueba' },
    texto: 'De mi consideración:\n\nEn atención al oficio Nro. UTP-450…',
    numero_quipux: null,
    faltan: [],
  },
  convenio: { faltan: ['El número de Quipux del oficio de aceptación: anótelo al corregir la práctica.'] },
})

describe('ConvenioOficioPasantia', () => {
  it('da el asunto y el texto para Quipux, y los dos PDF', () => {
    datos = base()
    montar()

    expect(screen.getByLabelText<HTMLInputElement>('Asunto').value).toBe(datos.oficio.asunto)
    expect(screen.getByLabelText<HTMLTextAreaElement>('Texto').value).toBe(datos.oficio.texto)
    expect(screen.getByText(/destinatario a Carlos Mina, Decano de Universidad Técnica de Prueba/)).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Copiar el texto' })).toBeTruthy()
    expect(screen.getByText(/anote el número de Quipux al corregir la práctica/)).toBeTruthy()

    fireEvent.click(screen.getByRole('button', { name: 'Borrador en PDF' }))
    fireEvent.click(screen.getByRole('button', { name: 'Descargar el convenio' }))
    expect(descargas.borradorOficio).toHaveBeenCalledOnce()
    expect(descargas.convenio).toHaveBeenCalledOnce()
  })

  it('avisa lo que falta y, con el número anotado, lo enseña', () => {
    datos = base()
    datos.oficio.numero_quipux = 'GADPE-DTH-2026-0912-O'
    datos.oficio.faltan = ['El tutor institucional: desígnelo en la ficha.']
    montar()

    expect(screen.getByText('En el texto quedan rayas en lugar de')).toBeTruthy()
    expect(screen.getByText('El tutor institucional: desígnelo en la ficha.')).toBeTruthy()
    expect(screen.getByText('En el papel quedan rayas para llenar a mano')).toBeTruthy()
    expect(screen.getByText(/Número de Quipux anotado: GADPE-DTH-2026-0912-O/)).toBeTruthy()
  })
})
