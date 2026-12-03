import { describe, expect, it } from 'vitest'
import { avisoDelCambioDeEstado, esEstadoAccion, tituloDelFalloDeEstado } from './estadoAccionPersonal'

/*
| La transición de una acción de personal notificaba siempre «Acción
| actualizada · La acción de personal avanzó de estado», también al anularla
| (revisión de diseño de Acciones de Personal, 2026-12-02).
*/

describe('avisoDelCambioDeEstado', () => {
  it('anular una acción registrada dice que se anuló y que su número deja de surtir efecto', () => {
    expect(avisoDelCambioDeEstado('anulada', { instrumento: 'accion_personal', codigo_registro: 'AP-2026-0012' }))
      .toEqual({ titulo: 'Acción anulada', mensaje: 'AP-2026-0012 deja de surtir efecto.' })
  })

  it('anular un borrador dice que no llegó a registrarse', () => {
    expect(avisoDelCambioDeEstado('anulada', { instrumento: 'accion_personal', codigo_registro: null }).mensaje)
      .toBe('No llegó a registrarse: no deja documento.')
  })

  it('suscribir y registrar dicen lo suyo', () => {
    expect(avisoDelCambioDeEstado('suscrita', null))
      .toEqual({ titulo: 'Acción suscrita', mensaje: 'Ahora espera su registro.' })
    expect(avisoDelCambioDeEstado('registrada', { codigo_registro: 'AP-2026-0013' }).mensaje)
      .toBe('Lleva el número AP-2026-0013 y ya consta en el expediente.')
  })

  it('el registro del contrato y el acto de autoridad hablan del acto, no de la acción (T12)', () => {
    expect(avisoDelCambioDeEstado('registrada', { instrumento: 'registro_contrato' }).titulo).toBe('Acto registrado')
    expect(avisoDelCambioDeEstado('anulada', { instrumento: 'acto_autoridad' }).titulo).toBe('Acto anulado')
  })
})

describe('tituloDelFalloDeEstado', () => {
  it('dice qué no se pudo hacer', () => {
    expect(tituloDelFalloDeEstado('anulada')).toBe('No se pudo anular la acción de personal')
    expect(tituloDelFalloDeEstado('notificada')).toBe('No se pudo notificar la acción de personal')
  })
})

describe('esEstadoAccion', () => {
  it('reconoce los cinco estados y nada más', () => {
    expect(esEstadoAccion('suscrita')).toBe(true)
    expect(esEstadoAccion('aprobada')).toBe(false)
    expect(esEstadoAccion('toString')).toBe(false)
  })
})
