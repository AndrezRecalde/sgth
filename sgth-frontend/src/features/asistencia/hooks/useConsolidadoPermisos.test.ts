import { describe, expect, it } from 'vitest'
import { nombreDelArchivo, type ParamsConsolidado } from './useConsolidadoPermisos'

/*
| La revisión del #767 encontró que el nombre del archivo exportado solo
| contaba el servidor y la unidad: un Excel filtrado por régimen o por lugar
| bajaba con el mismo nombre que el de toda la institución.
*/

const base: ParamsConsolidado = {
  fecha_inicio: '2026-11-01',
  fecha_fin:    '2026-11-30',
  tipo:         'personal',
}

describe('nombreDelArchivo', () => {
  it('sin filtros lleva solo el tipo y la fecha de inicio', () => {
    expect(nombreDelArchivo(base, 'xlsx')).toBe('consolidado_permisos_personal_2026-11-01.xlsx')
  })

  it('con un servidor lo nombra', () => {
    expect(nombreDelArchivo({ ...base, servidor_id: 42 }, 'pdf'))
      .toBe('consolidado_permisos_personal_servidor-42_2026-11-01.pdf')
  })

  it('con una unidad la nombra', () => {
    expect(nombreDelArchivo({ ...base, unidad_administrativa_id: 7 }, 'xlsx'))
      .toBe('consolidado_permisos_personal_unidad-7_2026-11-01.xlsx')
  })

  it('el servidor sigue mandando sobre la unidad, como antes', () => {
    expect(nombreDelArchivo({ ...base, servidor_id: 42, unidad_administrativa_id: 7 }, 'xlsx'))
      .toBe('consolidado_permisos_personal_servidor-42_2026-11-01.xlsx')
  })

  it('con un régimen lo nombra con su valor', () => {
    expect(nombreDelArchivo({ ...base, regimen_laboral: 'codigo_trabajo' }, 'xlsx'))
      .toBe('consolidado_permisos_personal_regimen-codigo_trabajo_2026-11-01.xlsx')
  })

  it('con un lugar lo nombra en minúsculas y con guiones', () => {
    expect(nombreDelArchivo({ ...base, lugar_trabajo: 'San Mateo' }, 'xlsx'))
      .toBe('consolidado_permisos_personal_lugar-san-mateo_2026-11-01.xlsx')
  })

  it('al lugar le quita las tildes', () => {
    expect(nombreDelArchivo({ ...base, lugar_trabajo: 'Edificio del Dispensario Médico' }, 'pdf'))
      .toBe('consolidado_permisos_personal_lugar-edificio-del-dispensario-medico_2026-11-01.pdf')
  })

  it('suma la unidad, el régimen y el lugar cuando viajan juntos', () => {
    const params: ParamsConsolidado = {
      ...base,
      tipo:                     'enfermedad',
      unidad_administrativa_id: 7,
      regimen_laboral:          'losep',
      lugar_trabajo:            'Edificio Central',
    }

    expect(nombreDelArchivo(params, 'xlsx'))
      .toBe('consolidado_permisos_enfermedad_unidad-7_regimen-losep_lugar-edificio-central_2026-11-01.xlsx')
  })
})
