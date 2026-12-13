'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { Button, Group } from '@mantine/core'
import {
  IconCalendarPlus, IconCalendarTime, IconFileSpreadsheet, IconIdBadge2, IconLock, IconTrash,
} from '@tabler/icons-react'
import { DataState, EmptyState, PageHeader, PageShell, StatusBadge } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { formatFecha } from '@/lib/fecha'
import { TONO_ESTADO_CAMPANA } from '../constants/documentosIdentidad'
import { esNoEncontrado, useAvanceCampana, useExcelCampana } from '../hooks/useCampanasDocumentos'
import { useConfirmarAccionesCampana } from '../hooks/useConfirmarAccionesCampana'
import { AvanceCampanaDetalle } from './AvanceCampanaDetalle'
import { alcanceDe } from './campanasDocumentos.columns'
import { ProrrogarCampanaModal } from './ProrrogarCampanaModal'

interface Props {
  campanaId: number
}

/**
 * El avance de una campaña de documentos
 * (docs/diseno-actualizacion-documentos-identidad.md, 7.2): quién entregó qué,
 * por documento y por unidad, los rechazos por motivo y el Excel de quienes
 * no entregaron. Desde aquí también se prorroga o se cierra.
 */
export function AvanceCampanaView({ campanaId }: Props) {
  const router = useRouter()
  const { data, isLoading, error, refetch } = useAvanceCampana(campanaId)
  const { descargar, descargando } = useExcelCampana()
  const { confirmarCierre, confirmarEliminacion } = useConfirmarAccionesCampana(
    () => router.push(ROUTES.SGTH.CAMPANAS_DOCUMENTOS),
  )
  const [prorrogando, setProrrogando] = useState(false)
  const campana = data?.campana
  // Un id que no existe no se arregla reintentando: es una campaña que no está
  // o que se eliminó. Los demás errores (red caída, 500) sí son fallos.
  const noEncontrada = esNoEncontrado(error)

  const acciones = campana && (
    <Group gap="sm">
      {campana.estado !== 'programada' && (
        <Button variant="default" leftSection={<IconFileSpreadsheet size={16} />} loading={descargando}
          onClick={() => void descargar(campana)}>
          Excel de quienes no entregaron
        </Button>
      )}
      {campana.estado === 'abierta' && (
        <>
          <Button variant="default" leftSection={<IconCalendarPlus size={16} />} onClick={() => setProrrogando(true)}>
            Prorrogar
          </Button>
          <Button variant="default" leftSection={<IconLock size={16} />} onClick={() => confirmarCierre(campana)}>
            Cerrar ahora
          </Button>
        </>
      )}
      {campana.estado === 'programada' && (
        <Button variant="light" color="red" leftSection={<IconTrash size={16} />}
          onClick={() => confirmarEliminacion(campana)}>
          Eliminar
        </Button>
      )}
    </Group>
  )

  return (
    <PageShell>
      <PageHeader
        title={campana?.nombre ?? 'Campaña de documentos'}
        backHref={ROUTES.SGTH.CAMPANAS_DOCUMENTOS}
        backLabel="Campañas de documentos"
        estado={campana && <StatusBadge tone={TONO_ESTADO_CAMPANA[campana.estado]}>{campana.estado_etiqueta}</StatusBadge>}
        description={campana
          ? `${campana.tipos_documento.map((d) => d.etiqueta).join(' y ')} · ${alcanceDe(campana)} · del ${formatFecha(campana.abre_el)} al ${formatFecha(campana.cierra_el)}`
          : undefined}
        actions={acciones}
      />

      <DataState loading={isLoading} error={noEncontrada ? undefined : error}
        errorTitle="No se pudo cargar el avance de la campaña" onRetry={() => void refetch()}
        empty={noEncontrada}
        emptyProps={{
          icon: IconIdBadge2,
          title: 'Campaña no encontrada',
          description: 'No existe o se eliminó. Vuelva al listado y ábrala desde allí.',
          action: (
            <Button variant="light" onClick={() => router.push(ROUTES.SGTH.CAMPANAS_DOCUMENTOS)}>
              Ver las campañas
            </Button>
          ),
        }}>
        {data?.avance
          ? <AvanceCampanaDetalle avance={data.avance} />
          : (
            <EmptyState
              icon={IconCalendarTime}
              title={`La campaña abre el ${formatFecha(campana?.abre_el)}`}
              description="El avance aparece cuando abra: ese día se fija a quién alcanza."
            />
          )}
      </DataState>

      <ProrrogarCampanaModal campana={prorrogando ? campana ?? null : null} onClose={() => setProrrogando(false)} />
    </PageShell>
  )
}
