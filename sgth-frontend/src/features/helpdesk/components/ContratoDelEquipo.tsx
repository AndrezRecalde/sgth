'use client'

import { Alert, Group, Stack, Text } from '@mantine/core'
import { IconAlertTriangle, IconFileCertificate } from '@tabler/icons-react'
import { StatusBadge } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import type { ContratoParaEscalar } from '../services/tiposProveedor'

/** «Del 01/01/2026 al 31/12/2026», o lo que haya de las dos fechas. */
export function vigenciaDe(c: Pick<ContratoParaEscalar, 'fecha_inicio' | 'fecha_fin'>): string {
  if (c.fecha_inicio && c.fecha_fin) return `Del ${formatFecha(c.fecha_inicio)} al ${formatFecha(c.fecha_fin)}`
  if (c.fecha_fin) return `Hasta el ${formatFecha(c.fecha_fin)}`
  if (c.fecha_inicio) return `Desde el ${formatFecha(c.fecha_inicio)}, sin fecha de fin`
  return 'Sin fechas de vigencia'
}

/**
 * El contrato de vigencia tecnológica al que está ligado el equipo, antes de
 * elegir con cuál se escala (observación del 2026-12-20): su vigencia, quién
 * lo administra y si con él se puede escalar. Vencido, o con un administrador
 * que no recibiría el aviso, lo dice aquí, sin abrir la lista.
 */
export function ContratoDelEquipo({ contrato }: { contrato: ContratoParaEscalar | null }) {
  if (!contrato) {
    return (
      <Alert color={SEMANTIC_COLOR.neutral} icon={<IconFileCertificate size={18} />} title="Contrato del equipo">
        El equipo no está ligado a un contrato de vigencia tecnológica. Elija el contrato que lo cubre.
      </Alert>
    )
  }

  const problema = !contrato.vigente
    ? `El contrato venció el ${formatFecha(contrato.fecha_fin)}: con él no se puede escalar. Elija otro contrato vigente que cubra el equipo.`
    : contrato.aviso_administrador

  return (
    <Alert color={problema ? SEMANTIC_COLOR.warning : SEMANTIC_COLOR.info}
      icon={problema ? <IconAlertTriangle size={18} /> : <IconFileCertificate size={18} />}
      title={`Contrato del equipo: ${contrato.proceso}`}>
      <Stack gap={4}>
        <Text size="sm">{[contrato.tipo_contrato_etiqueta ?? 'Sin tipo', contrato.proveedor].filter(Boolean).join(' · ')}</Text>
        <Group gap={6}>
          <Text size="sm">{vigenciaDe(contrato)}</Text>
          <StatusBadge tone={contrato.vigente ? 'success' : 'danger'}>{contrato.vigente ? 'Vigente' : 'Vencido'}</StatusBadge>
        </Group>
        <Text size="sm">Administrador: {contrato.administrador ?? 'sin administrador'}</Text>
        {problema && <Text size="sm" fw={500}>{problema}</Text>}
      </Stack>
    </Alert>
  )
}
