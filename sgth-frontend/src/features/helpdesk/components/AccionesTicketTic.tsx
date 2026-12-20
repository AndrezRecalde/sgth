'use client'

import { useState } from 'react'
import { Button, Group, Menu } from '@mantine/core'
import {
  IconArrowUpRight, IconBan, IconCategory, IconChevronDown, IconCircleCheck, IconDevices, IconHandGrab, IconMessageQuestion, IconPrinter, IconUserShare,
} from '@tabler/icons-react'
import { FormModal, MotivoModal } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { BuscarEquipoSelect } from '@/features/inventario-ti/components/BuscarEquipoSelect'
import { conElProveedor } from '../constants/estados'
import { useConstanciaTicket, useTicketTicMutations } from '../hooks/useTicketsTic'
import type { Ticket } from '../services/tipos'
import { AccionesProveedor } from './AccionesProveedor'
import { AsignarTicketModal } from './AsignarTicketModal'
import { CambiarCategoriaModal } from './CambiarCategoriaModal'
import { EscalarTicketModal } from './EscalarTicketModal'
import { ResolverTicketModal } from './ResolverTicketModal'

type Accion = 'asignar' | 'preguntar' | 'resolver' | 'escalar' | 'anular' | 'equipo' | 'categoria' | null

/**
 * Los pasos de TIC sobre un ticket, según su estado y quién mira: el principal
 * como botón y los demás en un menú. Que el paso exista lo vuelve a comprobar
 * el backend.
 */
export function AccionesTicketTic({ ticket: t }: { ticket: Ticket }) {
  const { usuario, hasPermiso } = useAuth()
  const { tomar, pedirInformacion, anular, vincularBien } = useTicketTicMutations()
  const constancia = useConstanciaTicket()
  const [accion, setAccion] = useState<Accion>(null)
  const [equipo, setEquipo] = useState<number | null>(t.bien?.id ?? null)

  const atiende = hasPermiso('gestionar-tickets')
  const reparte = hasPermiso('asignar-ticket')
  const esMio = t.tecnico_id === usuario?.id
  const enCurso = ['abierto', 'asignado', 'en_proceso', 'pendiente_usuario'].includes(t.estado)
  // Lo que el Jefe de TIC encargó (2026-12-14): no se pregunta a un usuario,
  // no se escala ni lleva categoría o constancia, y quien la tiene la anula.
  const actividad = t.es_actividad_relevante
  const cerrar = () => setAccion(null)

  // El técnico toma solo lo que le asignaron; lo que nadie tiene lo reparte el
  // coordinador, que también puede tomarlo para resolverlo él (2026-11-06).
  const puedeTomar = atiende && ['abierto', 'asignado'].includes(t.estado) && (esMio || reparte)
  const trabajando = atiende && ['en_proceso', 'pendiente_usuario'].includes(t.estado) && (esMio || reparte)
  // Sin técnico, quien reparte lo que hace es asignar: ese es el botón, y
  // tomarlo él pasa al menú. Con técnico, «Tomar» sigue siendo «empecé a
  // trabajarlo» (respuesta 5 de TIC, 2026-11-06).
  const asignarPrimero = reparte && !t.tecnico_id && t.estado === 'abierto'

  // La constancia física desde que está resuelto: el técnico la lleva y el
  // servidor firma en el sitio (2026-12-11). Del técnico del ticket o de quien
  // ve toda la mesa; si pasó por el proveedor, también del administrador del
  // contrato, que la pantalla no distingue por sus permisos (2026-12-20). El
  // backend lo vuelve a mirar.
  const imprime = !actividad && ['resuelto', 'cerrado'].includes(t.estado)
    && (hasPermiso('ver-tickets-todos') || (atiende && esMio) || Boolean(t.proveedor?.puede_imprimir_constancia))

  const secundarias = [
    { key: 'tomar', label: 'Tomarlo yo', icon: IconHandGrab, visible: puedeTomar && asignarPrimero },
    { key: 'asignar', label: t.tecnico_id ? 'Reasignar' : 'Asignar', icon: IconUserShare, visible: reparte && enCurso && t.estado !== 'pendiente_usuario' && !asignarPrimero },
    { key: 'preguntar', label: 'Pedir información', icon: IconMessageQuestion, visible: !actividad && trabajando && t.estado === 'en_proceso' },
    // Sin especialista que escalar (ya en el nivel 2, o en el 3 de vuelta del
    // proveedor), queda el proveedor, que no recibe un pedido de consumibles.
    { key: 'escalar', label: 'Escalar', icon: IconArrowUpRight, visible: !actividad && atiende && ['asignado', 'en_proceso'].includes(t.estado)
      && (t.nivel < 2 || !t.categoria?.es_consumibles) && (esMio || reparte) },
    { key: 'equipo', label: t.bien ? 'Cambiar el equipo' : 'Vincular un equipo', icon: IconDevices, visible: atiende && enCurso },
    // Quien lo atiende corrige un ticket mal clasificado (2026-11-05).
    { key: 'categoria', label: 'Cambiar la categoría', icon: IconCategory, visible: !actividad && atiende && enCurso && (esMio || reparte) },
    // Con el proveedor, anularlo sigue siendo de quien reparte (2026-12-19).
    { key: 'anular', label: 'Anular', icon: IconBan, visible: (enCurso || (reparte && conElProveedor(t.estado))) && (reparte || (actividad && esMio)) },
  ].filter((a) => a.visible)

  return (
    <>
      <Group gap="xs">
        <AccionesProveedor ticket={t} />
        {imprime && (
          <Button variant="subtle" leftSection={<IconPrinter size={16} />} loading={constancia.isPending}
            onClick={() => constancia.mutate({ id: t.id, folio: t.folio })}>
            Constancia
          </Button>
        )}
        {asignarPrimero && <Button variant="light" leftSection={<IconUserShare size={16} />} onClick={() => setAccion('asignar')}>Asignar</Button>}
        {puedeTomar && !asignarPrimero && <Button variant="light" leftSection={<IconHandGrab size={16} />} loading={tomar.isPending} onClick={() => tomar.mutate(t.id)}>Tomar</Button>}
        {trabajando && <Button variant="light" leftSection={<IconCircleCheck size={16} />} onClick={() => setAccion('resolver')}>Resolver</Button>}
        {secundarias.length > 0 && (
          <Menu position="bottom-end">
            <Menu.Target>
              <Button variant="light" rightSection={<IconChevronDown size={14} />}>Más</Button>
            </Menu.Target>
            <Menu.Dropdown>
              {secundarias.map((a) => (
                <Menu.Item key={a.key} leftSection={<a.icon size={14} />} color={a.key === 'anular' ? 'red' : undefined}
                  onClick={() => (a.key === 'tomar' ? tomar.mutate(t.id) : setAccion(a.key as Accion))}>
                  {a.label}
                </Menu.Item>
              ))}
            </Menu.Dropdown>
          </Menu>
        )}
      </Group>

      {accion === 'asignar' && <AsignarTicketModal ticket={t} onClose={cerrar} />}
      {accion === 'resolver' && <ResolverTicketModal ticket={t} onClose={cerrar} />}
      {accion === 'escalar' && <EscalarTicketModal ticket={t} onClose={cerrar} />}
      {accion === 'categoria' && <CambiarCategoriaModal ticket={t} onClose={cerrar} />}
      <MotivoModal
        opened={accion === 'preguntar'}
        onClose={cerrar}
        title={`Pedir información en ${t.folio}`}
        descripcion="La pregunta va a la conversación y el SLA queda en pausa hasta que el usuario responda."
        confirmLabel="Enviar la pregunta"
        etiqueta="Pregunta"
        placeholder="Ej.: ¿Qué mensaje de error le sale al abrir el programa?"
        cargando={pedirInformacion.isPending}
        onConfirm={(pregunta) => pedirInformacion.mutate({ id: t.id, pregunta }, { onSuccess: cerrar })}
      />
      <MotivoModal
        opened={accion === 'anular'}
        onClose={cerrar}
        title={`Anular ${t.folio}`}
        descripcion={actividad
          ? 'Duplicada o mal registrada: la actividad queda anulada y no va en el informe.'
          : 'Duplicado o mal registrado: el ticket deja de atenderse y el usuario verá el motivo.'}
        confirmLabel="Anular"
        destructiva
        cargando={anular.isPending}
        onConfirm={(motivo) => anular.mutate({ id: t.id, motivo }, { onSuccess: cerrar })}
      />
      <FormModal opened={accion === 'equipo'} onClose={cerrar} title={`Equipo de ${t.folio}`} submitLabel="Guardar"
        submitting={vincularBien.isPending}
        onSubmit={(e) => { e.preventDefault(); vincularBien.mutate({ id: t.id, bienId: equipo }, { onSuccess: cerrar }) }}>
        <BuscarEquipoSelect label="Equipo" soloPrincipales={false} placeholder="Código, serie o modelo"
          value={equipo} onChange={setEquipo}
          textoInicial={t.bien ? `${t.bien.codigo_institucional} · ${[t.bien.tipo, t.bien.modelo].filter(Boolean).join(' ')}` : undefined} />
      </FormModal>
    </>
  )
}
