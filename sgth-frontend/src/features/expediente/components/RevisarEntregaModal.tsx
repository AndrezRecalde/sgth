'use client'

import { useState } from 'react'
import { Checkbox, Grid } from '@mantine/core'
import { ModalFooter, SgthModal } from '@/components/ui'
import type { EntregaDocumento } from '@/types/api'
import { useResolverEntrega } from '../hooks/useDocumentosPorValidar'
import { siguienteEntrega } from '../utils/siguienteEntrega'
import { DatosDeLaEntrega } from './DatosDeLaEntrega'
import { nombreDelServidor } from './documentosPorValidar.columns'
import { FORM_RECHAZO_ENTREGA, RechazoEntrega } from './RechazoEntrega'
import { VisorEntrega } from './VisorEntrega'

interface Props {
  /** La bandeja como está, para saber cuál sigue. */
  entregas: EntregaDocumento[]
  /** La que se revisa; null, cerrada. */
  entregaId: number | null
  onCambiar: (id: number | null) => void
}

/**
 * Revisar una entrega (docs/diseno-actualizacion-documentos-identidad.md,
 * 7.3): el documento en grande a un lado y la ficha al otro. Validar la
 * archiva en el expediente; rechazar pide el motivo. Con «y seguir», después
 * de resolver se abre la siguiente: en una campaña de mil servidores ahorra
 * tiempo.
 */
export function RevisarEntregaModal({ entregas, entregaId, onCambiar }: Props) {
  const { validar, rechazar } = useResolverEntrega()
  const [seguir, setSeguir] = useState(true)
  const [rechazando, setRechazando] = useState(false)
  const entrega = entregas.find((e) => e.id === entregaId) ?? null

  const despues = (actual: EntregaDocumento) => {
    setRechazando(false)
    onCambiar(seguir ? siguienteEntrega(entregas, actual.id)?.id ?? null : null)
  }

  const cerrar = () => {
    setRechazando(false)
    onCambiar(null)
  }

  const ocupado = validar.isPending || rechazar.isPending

  return (
    <SgthModal opened={Boolean(entrega)} onClose={cerrar} size="85rem" closeOnClickOutside={!ocupado}
      title={entrega ? `${entrega.tipo_documento_etiqueta} de ${nombreDelServidor(entrega)}` : 'Revisar documento'}>
      {entrega && (
        <Grid key={entrega.id} gap="lg">
          <Grid.Col span={{ base: 12, md: 7 }}>
            <VisorEntrega entrega={entrega} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, md: 5 }}>
            {rechazando
              ? <RechazoEntrega documento={entrega.tipo_documento}
                  onRechazar={(motivo) => rechazar.mutate({ entrega, motivo }, { onSuccess: () => despues(entrega) })} />
              : <DatosDeLaEntrega entrega={entrega} />}
          </Grid.Col>
        </Grid>
      )}

      {entrega && (rechazando
        ? (
          <ModalFooter onCancel={() => setRechazando(false)} cancelLabel="Volver" submitLabel="Rechazar"
            destructiva form={FORM_RECHAZO_ENTREGA} submitting={rechazar.isPending} />
        )
        : (
          <ModalFooter onCancel={() => setRechazando(true)} cancelLabel="Rechazar…" submitLabel="Validar"
            onSubmit={() => validar.mutate(entrega, { onSuccess: () => despues(entrega) })}
            submitting={validar.isPending}
            leftSection={(
              <Checkbox size="xs" label="Al terminar, abrir la siguiente" checked={seguir}
                onChange={(e) => setSeguir(e.currentTarget.checked)} />
            )} />
        ))}
    </SgthModal>
  )
}
