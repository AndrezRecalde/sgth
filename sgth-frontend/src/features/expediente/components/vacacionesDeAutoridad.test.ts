import { describe, expect, it } from 'vitest'
import { avisoDeLasVacaciones } from './VacacionesDeAutoridadModal'

/*
| Las vacaciones del Prefecto que pasan de tres días preparan la subrogación
| por ley del Viceprefecto, como su licencia del Consejo (COOTAD Art. 52 núm.
| 1). La notificación dice si se preparó, y en ámbar si debía y no se pudo
| (revisión de diseño de Acciones de Personal, 2026-12-02).
*/

const cinco = { desde: '2026-07-06', hasta: '2026-07-10' }
const tres = { desde: '2026-07-07', hasta: '2026-07-09' }

describe('el aviso de las vacaciones de una autoridad', () => {
  it('cuenta que la subrogación por ley quedó en la bandeja', () => {
    const aviso = avisoDeLasVacaciones({ subrogacion_preparada: true }, { esPrefecto: true, ...cinco })

    expect(aviso.aviso).toBeFalsy()
    expect(aviso.titulo).toBe('Vacaciones registradas')
    expect(aviso.detalle).toMatch(/subrogación por ley del Viceprefecto quedó en borrador en la bandeja/)
  })

  it('en ámbar si el Prefecto se va más de tres días y no se preparó', () => {
    const aviso = avisoDeLasVacaciones({ subrogacion_preparada: false }, { esPrefecto: true, ...cinco })

    expect(aviso.aviso).toBe(true)
    expect(aviso.titulo).toBe('Vacaciones registradas sin subrogación por ley')
    expect(aviso.detalle).toMatch(/Registrar subrogación por ley/)
  })

  it('tres días o menos, o una autoridad que no es el Prefecto, no esperan subrogación', () => {
    expect(avisoDeLasVacaciones({ subrogacion_preparada: false }, { esPrefecto: true, ...tres }).aviso).toBeFalsy()
    expect(avisoDeLasVacaciones({ subrogacion_preparada: false }, { esPrefecto: false, ...cinco }))
      .toEqual({ titulo: 'Vacaciones registradas', detalle: expect.stringMatching(/salieron de su saldo/) })
  })
})
