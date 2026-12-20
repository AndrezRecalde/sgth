'use client'

import { Divider, Stack, Text } from '@mantine/core'
import { SectionCard, StatusBadge } from '@/components/ui'
import type { SemanticTone } from '@/config/design.tokens'
import { formatFechaHora } from '@/lib/fecha'
import { TONO_VEREDICTO } from '../constants/proveedor'
import type { Ticket } from '../services/tipos'
import type { EscalamientoProveedor } from '../services/tiposProveedor'
import { EscalamientoDetalle } from './EscalamientoDetalle'

/** En qué va cada vez que fue al proveedor. */
function situacion(e: EscalamientoProveedor): { texto: string; tono: SemanticTone } {
  if (e.veredicto) return { texto: e.veredicto_etiqueta ?? e.veredicto, tono: TONO_VEREDICTO[e.veredicto] }
  if (e.devuelto_en) return { texto: 'Devuelto a TIC', tono: 'neutral' }
  return e.recibido_en ? { texto: 'Con el proveedor', tono: 'info' } : { texto: 'Por recibir', tono: 'warning' }
}

/**
 * El recuadro «Proveedor» de la ficha (§4.5): el último requerimiento
 * completo y, si el ticket fue antes, una línea por cada vez. Las acciones
 * —recibir, devolver, el requerimiento, el veredicto— van con las demás del
 * ticket, arriba. Solo llega a quien lee las notas internas.
 */
export function ProveedorDelTicket({ ticket }: { ticket: Ticket }) {
  const [ultimo, ...antes] = ticket.proveedor?.escalamientos ?? []
  if (!ultimo) return null
  const ahora = situacion(ultimo)

  return (
    <SectionCard title="Proveedor" actions={<StatusBadge tone={ahora.tono}>{ahora.texto}</StatusBadge>}>
      <Stack gap="md">
        <EscalamientoDetalle ticketId={ticket.id} e={ultimo} />
        {antes.length > 0 && (
          <>
            <Divider />
            <Stack gap={4}>
              <Text size="xs" c="dimmed" fw={500}>Antes fue al proveedor</Text>
              {antes.map((e) => (
                <Text key={e.id} size="sm">
                  {e.numero} · {e.contrato?.proceso ?? '—'} · {situacion(e).texto} · {formatFechaHora(e.veredicto_en ?? e.devuelto_en ?? e.escalado_en, { conHora: false })}
                  {e.motivo_devolucion || e.resolucion_proveedor ? <Text span size="xs" c="dimmed"> — {e.motivo_devolucion ?? e.resolucion_proveedor}</Text> : null}
                </Text>
              ))}
            </Stack>
          </>
        )}
      </Stack>
    </SectionCard>
  )
}
