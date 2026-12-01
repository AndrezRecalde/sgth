import { describe, expect, it } from 'vitest'
import { z } from 'zod/v4'
import { esObligatorio } from './obligatorio'
import { completarVinculoSchemaPara } from '@/features/expediente/schemas/completarVinculo.schema'
import { notificacionSchema } from '@/features/expediente/schemas/notificacion.schema'

/*
| El asterisco sale del esquema, no de la memoria de quien escribe la pantalla
| (observación O1). Aquí se comprueba con los dos formularios que la prueba de
| Acciones de Personal citó: «Aprobar y registrar el vínculo», donde el número
| de contrato y la remuneración eran obligatorios sin asterisco, y «Cómo se
| notifica», donde «Qué pasó» tampoco lo llevaba.
*/

describe('esObligatorio · lo que el campo exige por sí solo', () => {
  const valores = { numero_contrato: '', remuneracion_propuesta: undefined, puede_marcar: true }
  const completarVinculoSchema = completarVinculoSchemaPara('servicios_ocasionales')

  it('el número de contrato y la remuneración, sí', () => {
    expect(esObligatorio(completarVinculoSchema, valores, 'numero_contrato')).toBe(true)
    expect(esObligatorio(completarVinculoSchema, valores, 'remuneracion_propuesta')).toBe(true)
  })

  it('lo opcional, no', () => {
    expect(esObligatorio(completarVinculoSchema, valores, 'resolucion_numero')).toBe(false)
    expect(esObligatorio(completarVinculoSchema, valores, 'partida_presupuestaria_id')).toBe(false)
  })

  it('el número de contrato no, si el vínculo no nace de un contrato (T9)', () => {
    expect(esObligatorio(completarVinculoSchemaPara('nombramiento_permanente'), valores, 'numero_contrato')).toBe(false)
    expect(esObligatorio(completarVinculoSchemaPara('codigo_trabajo'), valores, 'numero_contrato')).toBe(true)
  })

  it('un texto sin mínimo acepta la cadena vacía que deja un campo borrado: no es obligatorio', () => {
    const esquema = z.object({ nota: z.string() })

    expect(esObligatorio(esquema, { nota: '' }, 'nota')).toBe(false)
  })
})

describe('esObligatorio · lo que depende de otro campo', () => {
  it('«Qué pasó» es obligatorio cuando se notifica en persona', () => {
    expect(esObligatorio(notificacionSchema, { medio: 'personal' }, 'resultado')).toBe(true)
  })

  it('y no cuando se notifica por el portal', () => {
    expect(esObligatorio(notificacionSchema, { medio: 'portal' }, 'resultado')).toBe(false)
  })

  it('la razón y el testigo, solo si se negó', () => {
    const recibida = { medio: 'personal', resultado: 'recibida' }
    const negada = { medio: 'personal', resultado: 'negada' }

    expect(esObligatorio(notificacionSchema, recibida, 'testigo_cedula')).toBe(false)
    expect(esObligatorio(notificacionSchema, negada, 'testigo_cedula')).toBe(true)
    expect(esObligatorio(notificacionSchema, negada, 'razon')).toBe(true)
  })

  it('un error de formato en el propio campo no lo hace obligatorio: se pregunta vacío', () => {
    // La cédula del testigo se valida si se escribe; vacía, solo si se negó.
    expect(esObligatorio(notificacionSchema, { medio: 'personal', resultado: 'recibida', testigo_cedula: '12' }, 'testigo_cedula'))
      .toBe(false)
  })
})

describe('esObligatorio · rutas anidadas', () => {
  const esquema = z.object({
    vinculo: z.object({ tipo: z.string().min(1), nota: z.string().optional() }),
  })

  it('sigue la ruta con puntos', () => {
    expect(esObligatorio(esquema, { vinculo: {} }, 'vinculo.tipo')).toBe(true)
    expect(esObligatorio(esquema, { vinculo: {} }, 'vinculo.nota')).toBe(false)
  })

  it('un campo que no existe no es obligatorio', () => {
    expect(esObligatorio(esquema, { vinculo: {} }, 'vinculo.otro')).toBe(false)
  })
})
