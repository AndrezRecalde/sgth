import { describe, expect, it } from 'vitest'
import { vacioDelReporte } from './ReporteSiithPanel'

/*
| Con «Transcritos» y la lista vacía, el reporte decía «Ningún acto … se
| registró en el mes», aunque hubiera actos registrados que esperaban su
| transcripción: lo que faltaba era marcarlos, no registrarlos (revisión de
| diseño de Acciones de Personal, 2026-12-02).
*/

const mes = { etiqueta: 'noviembre de 2026' }

describe('vacioDelReporte', () => {
  it('pendientes: todo está ya en el portal', () => {
    expect(vacioDelReporte('pendientes', 'siith', mes)).toMatchObject({
      title: 'Nada pendiente de transcribir',
      description: 'Todo lo registrado hasta noviembre de 2026 ya está en el SIITH.',
    })
  })

  it('transcritos: no dice que no se registró nada, y manda a los pendientes', () => {
    const vacio = vacioDelReporte('transcritos', 'sut', mes)

    expect(vacio.title).toBe('Nada transcrito todavía')
    expect(vacio.description).toContain('se marcó como transcrito al SUT')
    expect(vacio.description).toContain('«Pendientes de transcribir»')
    expect(vacio.description).not.toContain('se registró')
  })

  it('todo el mes: dice qué revisar si esperaba alguno', () => {
    expect(vacioDelReporte('todos', 'siith', mes).description)
      .toBe('Ningún acto de las clases que se reportan al SIITH se registró en noviembre de 2026. Si esperaba alguno, revise «Qué se reporta».')
  })
})
