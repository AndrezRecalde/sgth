'use client'

import { Anchor, Text } from '@mantine/core'
import { DetailList, type DetailItem } from '@/components/ui'
import { formatFecha, formatFechaHora } from '@/lib/fecha'
import { useDocumentosProveedor } from '../hooks/useProveedorTicket'
import type { EscalamientoProveedor } from '../services/tiposProveedor'

const cuandoYQuien = (fecha: string | null, quien: string | null) =>
  [formatFechaHora(fecha), quien].filter(Boolean).join(' · ')

const texto = (t: string | null) => <Text size="sm" style={{ whiteSpace: 'pre-line' }}>{t ?? '—'}</Text>

/**
 * Una vez que el ticket fue al proveedor (§4.5): el requerimiento, el
 * contrato y quién lo administra hoy, cuándo se avisó, se recibió o se
 * devolvió, el diagnóstico de TIC y, con el veredicto, lo que hizo el
 * proveedor y su informe.
 */
export function EscalamientoDetalle({ ticketId, e }: { ticketId: number; e: EscalamientoProveedor }) {
  const { informe } = useDocumentosProveedor()
  const contrato = e.contrato

  const items: DetailItem[] = [
    { label: 'Requerimiento', value: e.numero },
    { label: 'Contrato', value: [contrato?.tipo_contrato_etiqueta, contrato?.proceso].filter(Boolean).join(' · ') || '—' },
    { label: 'Proveedor', value: contrato?.proveedor ?? '—' },
    { label: 'Administrador', value: contrato?.administrador ?? 'Sin administrador' },
    { label: 'Escalado', value: cuandoYQuien(e.escalado_en, e.escalado_por) },
    e.devuelto_en
      ? { label: 'Devuelto a TIC', value: cuandoYQuien(e.devuelto_en, e.devuelto_por) }
      : { label: 'Recibido', value: e.recibido_en ? cuandoYQuien(e.recibido_en, e.recibido_por) : 'Todavía no lo recibe el administrador' },
    // Un instante, no una fecha: en la hora local (`formatFecha` lee en UTC).
    ...(e.documento_generado_en ? [{ label: 'Requerimiento impreso', value: formatFechaHora(e.documento_generado_en, { conHora: false }) }] : []),
    { label: 'Diagnóstico de TIC', value: texto(e.diagnostico), ancho: true },
    ...(e.motivo_devolucion ? [{ label: 'Por qué lo devolvió', value: texto(e.motivo_devolucion), ancho: true }] : []),
  ]

  if (e.veredicto) {
    items.push(
      { label: 'Veredicto', value: e.veredicto_etiqueta ?? e.veredicto },
      { label: 'Atendió', value: [e.tecnico_proveedor, formatFecha(e.atendido_en)].filter(Boolean).join(' · ') || '—' },
      { label: 'Registrado', value: cuandoYQuien(e.veredicto_en, e.veredicto_por) },
      {
        label: 'Informe del proveedor',
        value: e.informe
          ? (
            <Anchor component="button" type="button" size="sm"
              onClick={() => informe.mutate({ id: ticketId, escalamientoId: e.id, nombre: e.informe?.nombre ?? `informe-${e.numero}.pdf` })}>
              {e.informe.nombre ?? 'Abrir el informe'}
            </Anchor>
          )
          : 'No se adjuntó',
      },
      { label: 'Resolución del proveedor', value: texto(e.resolucion_proveedor), ancho: true },
    )
  }

  return <DetailList columnas={2} items={items} />
}
