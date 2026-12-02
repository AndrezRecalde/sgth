'use client'

import { useState } from 'react'
import { useRouter } from 'next/navigation'
import { IconFileText, IconHeadset, IconPackages } from '@tabler/icons-react'
import { AvisoSinFicha, DataState, PageHeader, PageShell, SectionCard, SgthTable, type TableAction } from '@/components/ui'
import { ROUTES } from '@/config/routes'
import { useTieneFicha } from '@/hooks/useTieneFicha'
import { NuevoTicketModal, type PropuestaTicket } from '@/features/helpdesk/components/NuevoTicketModal'
import { useActaMia } from '@/features/inventario-ti/hooks/useCustodia'
import type { MiBien, MiEquipoTic } from '@/types/api'
import { useMisBienes } from '../hooks/useMisBienes'
import { columnasMisBienes, columnasMisEquiposTic } from './misBienes.columns'

/** Olympo respondió con error o no respondió: no quiere decir que no tenga bienes. */
const OLYMPO_NO_RESPONDIO = new Error('Olympo, el sistema financiero, no respondió.')

/**
 * «Mis bienes» (docs/diseno-bienes-olympo.md, 5.1): lo que el registro de
 * Activos Fijos y Bodega, en Olympo, tiene a nombre del servidor. Reemplaza a
 * «Mis equipos» (D1), así que conserva sus acciones:
 *
 * - un bien que también está en el inventario TIC se puede reportar a la mesa
 *   de ayuda, y su acta de TIC se abre si allí también es su custodio;
 * - los equipos de TIC que no están entre sus bienes de Olympo van aparte
 *   (D11), y ese bloque se ve aunque Olympo no responda.
 */
export function MisBienesView() {
  const router = useRouter()
  const tieneFicha = useTieneFicha()
  const { data, isLoading, error, refetch } = useMisBienes(tieneFicha)
  const acta = useActaMia()
  const [reporte, setReporte] = useState<PropuestaTicket | null>(null)

  const cabecera = (
    <PageHeader
      title="Mis bienes"
      description="Los que el registro de Activos Fijos y Bodega tiene a su nombre. Esa unidad los administra en el sistema financiero: si algo no coincide, se corrige allá."
    />
  )

  if (!tieneFicha) {
    return (
      <PageShell>
        {cabecera}
        <AvisoSinFicha motivo="Los bienes se buscan por la cédula de su expediente." />
      </PageShell>
    )
  }

  const reportar = (bienId: number | null) => { if (bienId) setReporte({ bienId }) }
  const verActa = (asignacionId: number | null) => { if (asignacionId) acta.mutate(asignacionId) }

  const accionesDeBien = (b: MiBien): TableAction[] => [
    { label: 'Reportar un problema', icon: <IconHeadset size={14} />, hidden: !b.bien_informatico_id, onClick: () => reportar(b.bien_informatico_id) },
    { label: 'Ver acta de entrega de TIC', icon: <IconFileText size={14} />, hidden: !b.asignacion_tic_id, onClick: () => verActa(b.asignacion_tic_id) },
  ]
  // El acta es de quien la firmó: el custodio en TIC, no quien solo lo usa.
  const accionesDeEquipo = (e: MiEquipoTic): TableAction[] => [
    { label: 'Reportar un problema', icon: <IconHeadset size={14} />, onClick: () => reportar(e.bien_informatico_id) },
    { label: 'Ver acta de entrega de TIC', icon: <IconFileText size={14} />, hidden: !e.es_custodio, onClick: () => verActa(e.asignacion_id) },
  ]

  const aSuCargo = data?.a_su_cargo ?? []
  const equiposTic = data?.equipos_tic ?? []

  return (
    <PageShell>
      {cabecera}

      <SectionCard title="A su cargo" description="Según el registro de Activos Fijos y Bodega, buscados por su cédula.">
        <DataState
          loading={isLoading}
          error={error ?? (data?.olympo_disponible === false ? OLYMPO_NO_RESPONDIO : null)}
          errorTitle="No se pudieron cargar sus bienes"
          errorHint="No quiere decir que no tenga bienes a su cargo: inténtelo más tarde."
          onRetry={() => refetch()}
          skeletonRows={3}
          empty={!aSuCargo.length}
          emptyProps={{
            icon: IconPackages,
            title: 'No tiene bienes a su cargo',
            description: 'Se buscan por su cédula en el registro de Activos Fijos y Bodega. '
              + 'Si le entregaron un bien y no aparece aquí, consulte a esa unidad.',
          }}
        >
          <SgthTable records={aSuCargo} columns={columnasMisBienes(accionesDeBien)} minHeight={120} />
        </DataState>
      </SectionCard>

      {equiposTic.length > 0 && (
        <SectionCard
          title="Equipos de TIC que usa"
          description="Del inventario de la Unidad de TIC. Si alguno falla, repórtelo desde su menú."
        >
          <SgthTable
            records={equiposTic}
            columns={columnasMisEquiposTic(accionesDeEquipo)}
            idAccessor="asignacion_id"
            minHeight={120}
          />
        </SectionCard>
      )}

      {/* Abre un ticket con el equipo ya elegido (subsistema TIC, 5.2). */}
      <NuevoTicketModal propuesta={reporte} onClose={() => setReporte(null)} onCreado={(t) => router.push(ROUTES.PORTAL.MI_TICKET(t.id))} />
    </PageShell>
  )
}
