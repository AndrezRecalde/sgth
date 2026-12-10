'use client'

import { useState } from 'react'
import Link from 'next/link'
import { useRouter } from 'next/navigation'
import { Button, Group, Select, Text } from '@mantine/core'
import { IconIdBadge2 } from '@tabler/icons-react'
import { DataState, PageHeader, PageShell, SgthTable, Toolbar } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useTodasUnidades } from '@/features/estructura/hooks/useUnidades'
import { useContainedInput } from '@/hooks/useContainedInput'
import { OPCIONES_DOCUMENTO_IDENTIDAD, esDocumentoIdentidad } from '../constants/documentosIdentidad'
import { useDocumentosPorValidar } from '../hooks/useDocumentosPorValidar'
import type { FiltrosDocumentosPorValidar } from '../services/documentosPorValidarService'
import { getDocumentosPorValidarColumns, nombreDelServidor } from './documentosPorValidar.columns'
import { RevisarEntregaModal } from './RevisarEntregaModal'

interface Props {
  /** Solo las de un servidor: el enlace del aviso de su expediente. */
  servidorId: number | null
}

/**
 * «Documentos por validar» (docs/diseno-actualizacion-documentos-identidad.md,
 * 7.3): la cédula y la papeleta que los servidores entregan desde el Portal,
 * de lo más viejo a lo más nuevo. Validar las archiva en el expediente;
 * rechazar deja el motivo para el servidor.
 */
export function DocumentosPorValidarView({ servidorId }: Props) {
  const router = useRouter()
  const compacto = useContainedInput('sm')
  const [filtros, setFiltros] = useState<FiltrosDocumentosPorValidar>({})
  const { data: entregas = [], isLoading, error, refetch } = useDocumentosPorValidar({ ...filtros, servidor_id: servidorId })
  // Sin filtros, para ofrecer las campañas que tienen algo por validar.
  const { data: todas = [] } = useDocumentosPorValidar({})
  const { data: unidades = [] } = useTodasUnidades()
  const [revisando, setRevisando] = useState<number | null>(null)

  const campanas = [...new Map(todas.flatMap((e) => (e.campana ? [[e.campana.id, e.campana.nombre] as const] : []))).entries()]
  const filtrado = Boolean(filtros.campana_id || filtros.tipo_documento || filtros.unidad_id || servidorId)
  const delServidor = servidorId ? entregas[0] : null

  const columns = getDocumentosPorValidarColumns({
    onRevisar:    (e) => setRevisando(e.id),
    onExpediente: (e) => e.servidor && router.push(ROUTES.SGTH.EXPEDIENTE_SERVIDOR(e.servidor.id)),
  })

  return (
    <PageShell>
      <PageHeader
        title="Documentos por validar"
        description="La cédula y la papeleta que los servidores entregan desde el Portal. No entran al expediente hasta que se validan."
      />

      {servidorId && (
        <Group gap="sm">
          <Text size="sm" c="dimmed">
            {delServidor ? `Solo las de ${nombreDelServidor(delServidor)}.` : 'Solo las de un servidor.'}
          </Text>
          <Button component={Link} href={ROUTES.SGTH.DOCUMENTOS_POR_VALIDAR} size="xs" variant="subtle">
            Ver todas
          </Button>
        </Group>
      )}

      <Toolbar>
        <Select label="Campaña" placeholder="Todas" clearable {...compacto} style={{ minWidth: 220 }}
          data={campanas.map(([id, nombre]) => ({ value: String(id), label: nombre }))}
          value={filtros.campana_id ? String(filtros.campana_id) : null}
          onChange={(v) => setFiltros((f) => ({ ...f, campana_id: v ? Number(v) : null }))} />
        <Select label="Documento" placeholder="Los dos" clearable {...compacto} style={{ minWidth: 200 }}
          data={OPCIONES_DOCUMENTO_IDENTIDAD}
          value={filtros.tipo_documento ?? null}
          onChange={(v) => setFiltros((f) => ({ ...f, tipo_documento: v && esDocumentoIdentidad(v) ? v : null }))} />
        <Select label="Unidad" placeholder="Todas" clearable searchable {...compacto} style={{ minWidth: 260 }}
          data={unidades.map((u) => ({ value: String(u.id), label: u.nombre ?? '' }))}
          value={filtros.unidad_id ? String(filtros.unidad_id) : null}
          onChange={(v) => setFiltros((f) => ({ ...f, unidad_id: v ? Number(v) : null }))} />
      </Toolbar>

      <DataState
        loading={isLoading}
        error={error}
        empty={!entregas.length}
        errorTitle="No se pudieron cargar los documentos por validar"
        onRetry={() => void refetch()}
        emptyProps={{
          icon: IconIdBadge2,
          title: filtrado ? 'Nada por validar con estos filtros' : 'No hay documentos por validar',
          description: filtrado
            ? 'Quite algún filtro para ver el resto.'
            : 'Cuando un servidor entregue su cédula o su papeleta desde el Portal, aparecerá aquí.',
        }}
      >
        <SgthTable records={entregas} columns={columns} minHeight={200}
          onRowClick={({ record }) => setRevisando(record.id)} />
      </DataState>

      <RevisarEntregaModal entregas={entregas} entregaId={revisando} onCambiar={setRevisando} />
    </PageShell>
  )
}
