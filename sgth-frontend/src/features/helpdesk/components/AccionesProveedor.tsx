'use client'

import { useState } from 'react'
import { Button } from '@mantine/core'
import { IconArrowBackUp, IconFileDescription, IconGavel, IconInbox } from '@tabler/icons-react'
import { useDocumentosProveedor, useProveedorMutations } from '../hooks/useProveedorTicket'
import type { Ticket } from '../services/tipos'
import { DevolverProveedorModal } from './DevolverProveedorModal'
import { VeredictoProveedorModal } from './VeredictoProveedorModal'

/**
 * Los pasos del administrador del contrato, o del jefe de TIC, sobre un
 * ticket escalado al proveedor (§4.5): recibirlo o devolverlo a TIC; ya
 * recibido, imprimir el requerimiento y registrar el veredicto. El
 * requerimiento se reimprime también después, mientras haya con qué.
 */
export function AccionesProveedor({ ticket: t }: { ticket: Ticket }) {
  const [accion, setAccion] = useState<'devolver' | 'veredicto' | null>(null)
  const { recibir } = useProveedorMutations()
  const { requerimiento } = useDocumentosProveedor()
  const gestiona = t.proveedor?.puede_gestionar ?? false
  // El último: el abierto, o el que cerró el veredicto.
  const ultimo = t.proveedor?.escalamientos[0]
  const cerrar = () => setAccion(null)

  return (
    <>
      {ultimo?.puede_imprimir_requerimiento && (
        <Button variant="subtle" leftSection={<IconFileDescription size={16} />} loading={requerimiento.isPending}
          onClick={() => requerimiento.mutate({ id: t.id, escalamientoId: ultimo.id, numero: ultimo.numero })}>
          Requerimiento
        </Button>
      )}
      {gestiona && t.estado === 'por_proveedor' && (
        <>
          <Button variant="default" leftSection={<IconArrowBackUp size={16} />} onClick={() => setAccion('devolver')}>Devolver a TIC</Button>
          <Button variant="light" leftSection={<IconInbox size={16} />} loading={recibir.isPending} onClick={() => recibir.mutate(t.id)}>Recibir</Button>
        </>
      )}
      {gestiona && t.estado === 'con_proveedor' && (
        <Button variant="light" leftSection={<IconGavel size={16} />} onClick={() => setAccion('veredicto')}>Registrar veredicto</Button>
      )}

      {accion === 'devolver' && <DevolverProveedorModal ticket={t} onClose={cerrar} />}
      {accion === 'veredicto' && <VeredictoProveedorModal ticket={t} onClose={cerrar} />}
    </>
  )
}
