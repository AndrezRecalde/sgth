'use client'

import Link from 'next/link'
import { Alert, Anchor } from '@mantine/core'
import { IconId } from '@tabler/icons-react'
import { ROUTES } from '@/config/routes'
import { useTieneFicha } from '@/hooks/useTieneFicha'
import { formatFecha } from '@/lib/fecha'
import { useMisDocumentosIdentidad } from '../hooks/useMisDocumentosIdentidad'
import { esDeCampana, type PedidoDocumento } from '../services/misDocumentosIdentidadService'

const EN_MINUSCULA: Record<PedidoDocumento['tipo_documento'], string> = {
  cedula_identidad:  'cédula',
  papeleta_votacion: 'papeleta de votación',
}

/**
 * En la portada del Portal, lo que Talento Humano le pide y todavía no
 * entregó (docs/diseno-actualizacion-documentos-identidad.md, 6.1). Si le
 * rechazaron algo, lo dice con el motivo. Sin nada que hacer, no se muestra.
 *
 * Solo lo que pide una campaña: la cédula que puede actualizar por su cuenta
 * (D2) se ofrece en la pestaña, no aquí.
 */
export function DocumentosPorEntregarAviso() {
  const pedidos = (useMisDocumentosIdentidad(useTieneFicha()).data?.pedidos ?? [])
    .filter(esDeCampana)
    .filter((p) => p.puede_entregar)

  if (!pedidos.length) return null

  const rechazado = pedidos.find((p) => p.estado === 'rechazado')
  const hasta = formatFecha(pedidos.map((p) => p.campana.cierra_el).sort()[0])

  return (
    <Alert variant="light" color={rechazado ? 'red' : 'amber'} icon={<IconId size={16} />}>
      {rechazado
        ? `Su ${EN_MINUSCULA[rechazado.tipo_documento]} fue rechazada: ${rechazado.entrega?.motivo_rechazo?.replace(/\.$/, '') ?? 'vea el motivo en su perfil'}. Puede subirla otra vez hasta el ${formatFecha(rechazado.campana.cierra_el)}. `
        : `Talento Humano le pide actualizar su ${pedidos.map((p) => EN_MINUSCULA[p.tipo_documento]).join(' y su ')} hasta el ${hasta}. `}
      <Anchor component={Link} href={ROUTES.PORTAL.MI_PERFIL_DOCUMENTOS} size="sm">
        Subir mis documentos
      </Anchor>
    </Alert>
  )
}
