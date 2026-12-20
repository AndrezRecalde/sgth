// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { MantineProvider } from '@mantine/core'
import permisosPorRol from '@/test/permisos-por-rol.json'
import { theme } from '@/config/mantine.theme'
import { useAuthStore } from '@/store/auth.store'
import type { Ticket } from '../services/tipos'
import type { EscalamientoProveedor } from '../services/tiposProveedor'
import { AccionesTicketTic } from './AccionesTicketTic'

/*
| Una actividad relevante (2026-12-14) es lo que el Jefe de TIC le encargó al
| técnico: no se le pregunta a un usuario, no se escala, no lleva categoría ni
| constancia, y el técnico que la tiene la anula si la registró mal.
|
| Con el proveedor (2026-12-19): el administrador del contrato recibe, devuelve
| y registra el veredicto, e imprime el requerimiento y la constancia; el
| técnico no tiene pasos mientras tanto, y quien reparte puede anularlo.
*/

const sinUso = { isPending: false, mutate: vi.fn(), mutateAsync: vi.fn() }
vi.mock('../hooks/useTicketsTic', () => ({
  useConstanciaTicket: () => sinUso,
  useTicketTicMutations: () => ({ tomar: sinUso, pedirInformacion: sinUso, anular: sinUso, vincularBien: sinUso }),
}))
vi.mock('../hooks/useProveedorTicket', () => ({
  useProveedorMutations: () => ({ recibir: sinUso, devolver: sinUso, veredicto: sinUso, escalar: sinUso }),
  useDocumentosProveedor: () => ({ requerimiento: sinUso, informe: sinUso }),
}))
vi.mock('@/features/inventario-ti/components/BuscarEquipoSelect', () => ({ BuscarEquipoSelect: () => null }))

const TECNICO = 7

function ticket(cambios: Partial<Ticket>): Ticket {
  return {
    id: 1, folio: 'TIC-2026-00031', estado: 'en_proceso', estado_etiqueta: 'En proceso', prioridad: 'media', prioridad_etiqueta: 'Media',
    canal: 'tic', tipo_ticket: 'atencion', es_actividad_relevante: false, pedido: null, nivel: 1,
    tipo_soporte: null, tipo_soporte_etiqueta: null,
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

function montar(t: Ticket, id: number, rol: 'tecnico-dtic' | 'jefe-tic') {
  useAuthStore.setState({
    isAuthenticated: true,
    usuario: { id, email: `prueba.${rol}@gadpe.test`, roles: [rol], permisos: permisosPorRol[rol] },
  })
  render(<MantineProvider theme={theme} env="test"><AccionesTicketTic ticket={t} /></MantineProvider>)
}

function abrirComoTecnico(t: Ticket) {
  montar(t, TECNICO, 'tecnico-dtic')
  fireEvent.click(screen.getByRole('button', { name: 'Más' }))

  return screen.getAllByRole('menuitem').map((i) => i.textContent)
}

/** Los botones a la vista, sin el menú. */
const botones = () => screen.getAllByRole('button').map((b) => b.textContent)

const ESCALAMIENTO: EscalamientoProveedor = {
  id: 5, numero: 'RP-2026-0001', abierto: true, contrato: null, diagnostico: 'La fuente no enciende.',
  escalado_por: 'Mina Luis', escalado_en: '2026-12-19T10:00:00-05:00', recibido_por: null, recibido_en: null,
  devuelto_por: null, devuelto_en: null, motivo_devolucion: null, documento_generado_en: null, puede_imprimir_requerimiento: false,
  veredicto: null, veredicto_etiqueta: null, resolucion_proveedor: null, atendido_en: null, tecnico_proveedor: null,
  informe: null, veredicto_por: null, veredicto_en: null, mantenimiento_id: null,
}

/** Escalado al proveedor; `gestiona`: quien mira es el administrador del contrato. */
const conElProveedor = (estado: 'por_proveedor' | 'con_proveedor', gestiona: boolean, e: Partial<EscalamientoProveedor> = {}) => ticket({
  estado, estado_etiqueta: '', nivel: 3,
  proveedor: { puede_gestionar: gestiona, puede_imprimir_constancia: gestiona, escalamientos: [{ ...ESCALAMIENTO, ...e }] },
})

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

  it('de vuelta del proveedor, en el nivel 3, se puede volver a escalar; un pedido de consumibles no', () => {
    expect(abrirComoTecnico(ticket({ nivel: 3 }))).toContain('Escalar')
    cleanup()
    expect(abrirComoTecnico(ticket({ nivel: 3, categoria: { id: 9, nombre: 'Consumibles', es_hardware: true, es_consumibles: true } })))
      .not.toContain('Escalar')
  })
})

describe('Con el proveedor', () => {
  it('el técnico no tiene pasos mientras el administrador no lo devuelve', () => {
    montar(conElProveedor('por_proveedor', false), TECNICO, 'tecnico-dtic')

    expect(screen.queryAllByRole('button')).toHaveLength(0)
  })

  it('el administrador lo recibe o lo devuelve; recibido, imprime el requerimiento y registra el veredicto', () => {
    montar(conElProveedor('por_proveedor', true), 40, 'tecnico-dtic')
    expect(botones()).toEqual(['Devolver a TIC', 'Recibir'])
    cleanup()

    montar(conElProveedor('con_proveedor', true, { recibido_en: '2026-12-19T11:00:00-05:00', puede_imprimir_requerimiento: true }), 40, 'tecnico-dtic')
    expect(botones()).toEqual(['Requerimiento', 'Registrar veredicto'])
  })

  it('resuelto por el proveedor, el administrador imprime la constancia aunque no sea el técnico', () => {
    montar({ ...conElProveedor('con_proveedor', true), estado: 'resuelto' }, 40, 'tecnico-dtic')

    expect(botones()).toContain('Constancia')
  })

  it('quien reparte lo puede anular mientras está con el proveedor', () => {
    montar(conElProveedor('con_proveedor', false), 3, 'jefe-tic')
    fireEvent.click(screen.getByRole('button', { name: 'Más' }))

    expect(screen.getAllByRole('menuitem').map((i) => i.textContent)).toEqual(['Anular'])
  })
})
