import { describe, expect, it } from 'vitest'
import { z } from 'zod/v4'

/*
| El arranque de las pruebas (src/test/setup.ts) llama a `zodEnEspanol()`, como
| la aplicación en src/app/Providers.tsx. Aquí se mira qué dice cada regla sin
| texto propio (hallazgo T10).
*/
const mensajeDe = (esquema: z.ZodType, valor: unknown): string | undefined =>
  esquema.safeParse(valor).error?.issues[0]?.message

describe('zodEnEspanol · textos', () => {
  it('el tope y el mínimo, con la redacción de los esquemas', () => {
    expect(mensajeDe(z.string().max(1000), 'a'.repeat(1001))).toBe('Máximo 1000 caracteres')
    expect(mensajeDe(z.string().min(5), 'abc')).toBe('Mínimo 5 caracteres')
    expect(mensajeDe(z.string().length(10), 'abc')).toBe('Debe tener 10 caracteres')
  })

  it('el texto vacío que debía tener algo es «Requerido»', () => {
    expect(mensajeDe(z.string().min(1), '')).toBe('Requerido')
    expect(mensajeDe(z.string(), undefined)).toBe('Requerido')
  })
})

describe('zodEnEspanol · números', () => {
  it('vacío, null o NaN —el NumberInput sin valor— es «Requerido»', () => {
    expect(mensajeDe(z.number(), undefined)).toBe('Requerido')
    expect(mensajeDe(z.number(), null)).toBe('Requerido')
    expect(mensajeDe(z.number(), Number.NaN)).toBe('Requerido')
  })

  it('topes, mínimos y enteros', () => {
    expect(mensajeDe(z.number().max(5), 6)).toBe('Máximo 5')
    expect(mensajeDe(z.number().lt(5), 5)).toBe('Menor que 5')
    expect(mensajeDe(z.number().min(3), 2)).toBe('Mínimo 3')
    expect(mensajeDe(z.number().gt(3), 3)).toBe('Mayor que 3')
    expect(mensajeDe(z.number().nonnegative(), -1)).toBe('No puede ser negativo')
    expect(mensajeDe(z.number().positive(), 0)).toBe('Debe ser mayor que cero')
    expect(mensajeDe(z.number().int(), 1.5)).toBe('Sin decimales')
  })
})

describe('zodEnEspanol · lo demás', () => {
  it('una regla con su propio texto lo conserva', () => {
    expect(mensajeDe(z.string().max(3, 'Propio'), 'abcd')).toBe('Propio')
    expect(mensajeDe(z.number({ message: 'Indique los días' }), undefined)).toBe('Indique los días')
  })

  it('lo que el mapa no cubre lo dice el español de Zod, no el inglés', () => {
    expect(mensajeDe(z.enum(['a', 'b']), 'c')).toMatch(/^Opción inválida/)
    expect(mensajeDe(z.string().email(), 'no-es-correo')).not.toMatch(/Invalid/)
  })
})
