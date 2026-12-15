'use client'

import Link from 'next/link'
import { Alert, Anchor, Checkbox, Stack, Text } from '@mantine/core'
import { IconAlertTriangle } from '@tabler/icons-react'
import { ROUTES } from '@/config/routes'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import type { TicketRecienteEquipo } from '../services/tipos'

interface Props {
  reciente: TicketRecienteEquipo
  /** El mantenimiento va ligado a ese ticket. */
  ligado: boolean
  onLigar: (ligar: boolean) => void
}

/**
 * El ticket del equipo resuelto en los últimos 7 días, en «Registrar
 * mantenimiento» (2026-12-15). Si ya dejó su mantenimiento, avisa que ese
 * trabajo ya quedó; si se resolvió sin él, deja ligar el nuevo a ese ticket,
 * para que vaya en su fila del informe de actividades. No impide registrar.
 */
export function AvisoTicketReciente({ reciente, ligado, onLigar }: Props) {
  // Abre en otra pestaña, para no perder el formulario; el técnico abre solo
  // los tickets que tiene asignados.
  const folio = reciente.puede_ver
    ? <Anchor component={Link} href={ROUTES.TIC.TICKET(reciente.id)} target="_blank" size="sm" fw={700}
        style={{ whiteSpace: 'nowrap' }}>{reciente.folio}</Anchor>
    : <b style={{ whiteSpace: 'nowrap' }}>{reciente.folio}</b>
  // «del equipo 903001», no «de el equipo».
  const delEquipo = reciente.equipo ? <>del equipo <b>{reciente.equipo}</b></> : 'de este equipo'
  const fecha = <b>{formatFecha(reciente.resuelto_en)}</b>

  return (
    <Alert color={SEMANTIC_COLOR.warning} variant="light" icon={<IconAlertTriangle size={18} />}>
      {reciente.mantenimiento ? (
        <Text size="sm">
          {reciente.equipo ? <>El equipo <b>{reciente.equipo}</b></> : 'Este equipo'} ya tiene un mantenimiento{' '}
          <b>{reciente.mantenimiento.toLowerCase()}</b> del ticket {folio}, resuelto el {fecha}. Si es el mismo trabajo,
          ya quedó registrado con el ticket: no hace falta registrarlo otra vez.
        </Text>
      ) : (
        <Stack gap="xs">
          <Text size="sm">
            El ticket {folio} {delEquipo} se resolvió el {fecha} sin dejar mantenimiento. Si es ese trabajo, márquelo aquí abajo.
          </Text>
          <Checkbox label={`Es del ticket ${reciente.folio}`} checked={ligado} onChange={(e) => onLigar(e.currentTarget.checked)} />
        </Stack>
      )}
    </Alert>
  )
}
