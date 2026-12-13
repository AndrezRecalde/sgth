'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { Button } from '@mantine/core'
import { IconIdBadge2, IconPlus } from '@tabler/icons-react'
import { DataState, PageHeader, PageShell, SgthTable } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import type { CampanaDocumentos } from '@/types/api'
import { useCampanasDocumentos } from '../hooks/useCampanasDocumentos'
import { useConfirmarAccionesCampana } from '../hooks/useConfirmarAccionesCampana'
import { CampanaDocumentosModal } from './CampanaDocumentosModal'
import { getCampanasDocumentosColumns } from './campanasDocumentos.columns'
import { ProrrogarCampanaModal } from './ProrrogarCampanaModal'

/**
 * «Campañas de documentos» (docs/diseno-actualizacion-documentos-identidad.md,
 * 7.2): con ellas Talento Humano pide la cédula, la papeleta o las dos a los
 * servidores, que las entregan desde el Portal. Solo admin-uath.
 */
export function CampanasDocumentosView() {
  const router = useRouter()
  const { data: campanas = [], isLoading, error, refetch } = useCampanasDocumentos()
  const { confirmarCierre, confirmarEliminacion } = useConfirmarAccionesCampana()
  // `null` cerrado; `'nueva'` para crear; una campaña para editarla.
  const [editando, setEditando] = useState<CampanaDocumentos | 'nueva' | null>(null)
  const [prorrogando, setProrrogando] = useState<CampanaDocumentos | null>(null)

  const columns = getCampanasDocumentosColumns({
    onAvance:    (c) => router.push(ROUTES.SGTH.CAMPANA_DOCUMENTOS(c.id)),
    onEditar:    setEditando,
    onProrrogar: setProrrogando,
    onCerrar:    confirmarCierre,
    onEliminar:  confirmarEliminacion,
  })

  return (
    <PageShell>
      <PageHeader
        title="Campañas de documentos"
        description="Pida a los servidores que actualicen su cédula o su papeleta de votación desde el Portal. Lo que entregan espera en «Documentos por validar»."
        actions={(
          <Button variant="light" leftSection={<IconPlus size={16} />} onClick={() => setEditando('nueva')}>
            Nueva campaña
          </Button>
        )}
      />

      <DataState
        loading={isLoading}
        error={error}
        empty={!campanas.length}
        errorTitle="No se pudieron cargar las campañas de documentos"
        onRetry={() => void refetch()}
        emptyProps={{
          icon: IconIdBadge2,
          title: 'Todavía no hay campañas',
          description: 'Cree una para pedir la cédula o la papeleta de votación a todos los servidores, a una unidad o a un régimen.',
          action: <Button variant="light" onClick={() => setEditando('nueva')}>Nueva campaña</Button>,
        }}
      >
        <SgthTable
          records={campanas}
          columns={columns}
          minHeight={200}
          onRowClick={({ record }) => router.push(ROUTES.SGTH.CAMPANA_DOCUMENTOS(record.id))}
        />
      </DataState>

      <CampanaDocumentosModal
        campana={editando === 'nueva' ? null : editando}
        opened={editando !== null}
        onClose={() => setEditando(null)}
      />
      <ProrrogarCampanaModal campana={prorrogando} onClose={() => setProrrogando(null)} />
    </PageShell>
  )
}
