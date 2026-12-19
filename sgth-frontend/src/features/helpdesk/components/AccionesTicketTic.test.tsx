// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import permisosPorRol from '@/test/permisos-por-rol.json'
import { theme } from '@/config/mantine.theme'
import { useAuthStore } from '@/store/auth.store'
import type { Ticket } from '../services/tipos'
import { AccionesTicketTic } from './AccionesTicketTic'

/*
| Una actividad relevante (2026-12-14) es lo que el Jefe de TIC le encargó al
| técnico: no se le pregunta a un usuario, no se escala, no lleva categoría ni
| constancia, y el técnico que la tiene la anula si la registró mal.
*/

const sinUso = { isPending: false, mutate: vi.fn(), mutateAsync: vi.fn() }
vi.mock('../hooks/useTicketsTic', () => ({
  useConstanciaTicket: () => sinUso,
  useTicketTicMutations: () => ({ tomar: sinUso, pedirInformacion: sinUso, anular: sinUso, vincularBien: sinUso }),
}))
vi.mock('@/features/inventario-ti/components/BuscarEquipoSelect', () => ({ BuscarEquipoSelect: () => null }))

const TECNICO = 7

function ticket(cambios: Partial<Ticket>): Ticket {
  return {
    id: 1, folio: 'TIC-2026-00031', estado: 'en_proceso', estado_etiqueta: 'En proceso', prioridad: 'media', prioridad_etiqueta: 'Media',
    canal: 'tic', tipo_ticket: 'incidente', es_actividad_relevante: false, pedido: null, nivel: 1,
    tipo_mantenimiento: null, tipo_mantenimiento_etiqueta: null, cierra_al_resolver: false,
    asunto: 'Respaldo de los buzones', descripcion: 'Sacar el respaldo antes de la migración.', solucion: null, reabierto_veces: 0,
    motivo_anulacion: null, created_at: '2026-12-14T10:00:00-05:00', resuelto_en: null, fecha_cierre: null, anulado_en: null,
    solicitante_id: 3, tecnico_id: TECNICO,
    sla: {
      estado: null, respuesta_horas: null, resolucion_horas: null, vence_respuesta_en: null, primera_respuesta_en: null,
      vence_en: null, pausado_desde: null, vencido_en: null,
    },
    categoria: { id: 2, nombre: 'Software', es_hardware: false },
    ...cambios,
  }
}

function abrirComoTecnico(t: Ticket) {
  useAuthStore.setState({
    isAuthenticated: true,
    usuario: { id: TECNICO, email: 'prueba.tecnico-dtic@gadpe.test', roles: ['tecnico-dtic'], permisos: permisosPorRol['tecnico-dtic'] },
  })
  render(<MantineProvider theme={theme} env="test"><AccionesTicketTic ticket={t} /></MantineProvider>)
  fireEvent.click(screen.getByRole('button', { name: 'Más' }))

  return screen.getAllByRole('menuitem').map((i) => i.textContent)
}

afterEach(cleanup)

describe('Acciones del técnico sobre un ticket', () => {
  it('en un ticket de atención: pedir información, escalar y cambiar la categoría, sin anular', () => {
    const opciones = abrirComoTecnico(ticket({}))

    expect(opciones).toEqual(expect.arrayContaining(['Pedir información', 'Escalar', 'Cambiar la categoría']))
    expect(opciones).not.toContain('Anular')
  })

  it('en su actividad relevante: solo el equipo y anular', () => {
    const opciones = abrirComoTecnico(ticket({
      tipo_ticket: 'actividad_relevante', es_actividad_relevante: true, categoria: null,
      pedido: { referencia: null, fecha: '2026-12-14' },
    }))

    expect(opciones).toEqual(['Vincular un equipo', 'Anular'])
  })
})
