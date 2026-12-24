import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mesAnterior } from './rangoDeDeclaraciones'

describe('mesAnterior', () => {
  beforeEach(() => { vi.useFakeTimers() })
  afterEach(() => { vi.useRealTimers() })

  it.each([
    ['2026-02-05T10:00:00', '2026-01-01', '2026-01-31'],
    ['2027-01-10T10:00:00', '2026-12-01', '2026-12-31'],
    ['2028-03-31T10:00:00', '2028-02-01', '2028-02-29'],
  ])('el %s es del %s al %s: el mes entero', (hoy, desde, hasta) => {
    vi.setSystemTime(new Date(hoy))

    expect(mesAnterior()).toEqual({ desde, hasta })
  })
})
