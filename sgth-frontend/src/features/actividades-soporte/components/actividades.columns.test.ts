import { describe, expect, it } from 'vitest'
import type { ActividadSoporte, TipoActividadSoporte } from '../services/actividadesSoporteService'
import { enlaceDeActividad } from './actividades.columns'

const actividad = (tipo: TipoActividadSoporte, id: number | null): ActividadSoporte => ({
  tipo, tipo_etiqueta: '', fecha: '2026-12-10', referencia: 'X', id, descripcion: '', detalle: '',
})

describe('enlaceDeActividad', () => {
  it('lleva a lo que se atendió: el ticket, el equipo, el préstamo, la constatación o el consumible', () => {
    expect(enlaceDeActividad(actividad('ticket', 6))).toBe('/tic/tickets/6')
    // La actividad relevante también es un ticket de la mesa de ayuda (2026-12-14).
    expect(enlaceDeActividad(actividad('actividad', 9))).toBe('/tic/tickets/9')
    expect(enlaceDeActividad(actividad('mantenimiento', 756))).toBe('/tic/inventario/equipos/756')
    expect(enlaceDeActividad(actividad('baja', 756))).toBe('/tic/inventario/equipos/756')
    expect(enlaceDeActividad(actividad('recepcion', 3))).toBe('/tic/prestamos/3')
    expect(enlaceDeActividad(actividad('constatacion', 1))).toBe('/tic/inventario/constataciones/1')
    expect(enlaceDeActividad(actividad('consumible', 2))).toBe('/tic/inventario/consumibles/2')
  })

  it('sin id, sin enlace', () => {
    expect(enlaceDeActividad(actividad('ticket', null))).toBeNull()
  })
})
