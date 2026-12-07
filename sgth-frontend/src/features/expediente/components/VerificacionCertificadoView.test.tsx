// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import { theme } from '@/config/mantine.theme'
import type { CertificadoVerificado } from '../services/verificacionCertificadoService'
import { VerificacionCertificadoView } from './VerificacionCertificadoView'

/*
| La misma página comprueba el certificado laboral y, desde el PR 5 de
| pasantías (docs/diseno-pasantias.md, 6.7), el certificado de culminación o
| la constancia de horas de un estudiante: ese no vence y enseña el período y
| las horas en vez del puesto y el tiempo de servicio.
*/

let certificado: CertificadoVerificado

vi.mock('../hooks/useVerificacionCertificado', () => ({
  useVerificacionCertificado: () => ({ data: certificado, isLoading: false, error: null }),
}))

const COMUNES = {
  nombre_completo: 'Quiñónez Cortez María José',
  cedula: '••••••4567',
  unidad: 'Dirección de Planificación',
  emitido_en: '2027-03-01',
  firmante: 'Valencia Rosa',
  firmante_cargo: 'Director de Talento Humano',
}

const montar = () => render(<MantineProvider theme={theme}><VerificacionCertificadoView codigo={certificado.codigo} /></MantineProvider>)

describe('VerificacionCertificadoView', () => {
  it('el de una pasantía es auténtico sin vencer, con su período y sus horas', () => {
    certificado = {
      ...COMUNES, tipo: 'pasantia', codigo: 'PP-7KQ2-M9XD-4TRA', documento: 'Certificado de culminación',
      tipo_documento: 'cedula',
      modalidad: 'Práctica preprofesional laboral', desde: '2026-12-07', hasta: '2027-02-26', horas: 354,
    }
    montar()

    expect(screen.getByText('Documento auténtico')).toBeTruthy()
    expect(screen.getByText('Cédula')).toBeTruthy()
    expect(screen.getByText('Certificado de culminación')).toBeTruthy()
    expect(screen.getByText('Práctica preprofesional laboral')).toBeTruthy()
    expect(screen.getByText('354')).toBeTruthy()
    expect(screen.queryByText('Válido hasta')).toBeNull()
    expect(screen.queryByText('Tiempo de servicio')).toBeNull()
  })

  it('con pasaporte, lo nombra como pasaporte y no como cédula', () => {
    // Revisión del #769: el papel dice «con pasaporte N.º» y la página decía «Cédula».
    certificado = {
      ...COMUNES, cedula: '••••3456', tipo: 'pasantia', codigo: 'PP-7KQ2-M9XD-4TRB', documento: 'Constancia de horas cumplidas',
      tipo_documento: 'pasaporte',
      modalidad: 'Pasantía', desde: '2026-12-07', hasta: '2027-01-15', horas: 180,
    }
    montar()

    expect(screen.getByText('Pasaporte')).toBeTruthy()
    expect(screen.queryByText('Cédula')).toBeNull()
    expect(screen.getByText(/El pasaporte se muestra parcialmente/)).toBeTruthy()
  })

  it('el laboral vencido sigue diciendo que venció', () => {
    certificado = {
      ...COMUNES, tipo: 'laboral', codigo: 'CL-AAAA-BBBB-CCCC', documento: 'Certificado laboral',
      puesto: 'Analista', anios_servicio: 3, vence_en: '2026-10-01', vigente: false,
    }
    montar()

    expect(screen.getByText('Auténtico, pero vencido')).toBeTruthy()
    expect(screen.getByText('Válido hasta')).toBeTruthy()
    expect(screen.getByText('3 años')).toBeTruthy()
    expect(screen.queryByText('Horas cumplidas')).toBeNull()
  })
})
