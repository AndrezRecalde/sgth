'use client'

import { useState } from 'react'
import { Alert, Select, Stack, Text } from '@mantine/core'
import { IconInbox, IconInfoCircle } from '@tabler/icons-react'
import { DataState, MotivoModal, PAGINACION_ES, SgthTable, Toolbar, confirmar, notificar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { abrirOGuardarArchivo } from '@/lib/archivo'
import { plural } from '@/lib/plural'
import { getApiErrorMessage } from '@/types/api'
import { usePrepararSolicitud, useRechazarSolicitud, useSolicitudesAccion } from '../hooks/useSolicitudesAccion'
import { solicitudesAccionService } from '../services/solicitudesAccionService'
import { usePuedePrepararAcciones } from '../hooks/usePuedePrepararAccion'
import type { EstadoSolicitudAccion, SolicitudAccion } from '@/features/portal/services/misSolicitudesService'
import { accionesDeLaSolicitud, getSolicitudesDelPortalColumns } from './solicitudesDelPortal.columns'

const POR_PAGINA = 15

const ESTADOS = [
  { value: 'pendiente', label: 'Pendientes' },
  { value: 'atendida', label: 'Atendidas' },
  { value: 'rechazada', label: 'Rechazadas' },
  { value: 'retirada', label: 'Retiradas' },
]

/**
 * Las solicitudes del portal (diseño, 9.13; fase 6.3b): renuncia, licencia sin
 * remuneración y jubilación. Se atienden preparando la acción —un borrador en
 * la bandeja, con sus datos— o se rechazan con el motivo, que el servidor ve.
 * La renuncia sin respuesta en 15 días se tiene por aceptada (Reglamento a la
 * LOSEP, Art. 102): ya no se rechaza.
 */
export function SolicitudesDelPortalPanel() {
  const contained = useContainedInput('sm')
  const [estado, setEstado] = useState<EstadoSolicitudAccion | null>('pendiente')
  // Por páginas: con «Atendidas» o sin filtro traía el historial entero.
  const [pagina, setPagina] = useState(1)
  const { data, isLoading, error, refetch } = useSolicitudesAccion({ estado, page: pagina, per_page: POR_PAGINA })
  const preparar = usePrepararSolicitud()
  const puedePreparar = usePuedePrepararAcciones()
  const rechazar = useRechazarSolicitud()
  const [rechazando, setRechazando] = useState<SolicitudAccion | null>(null)
  const solicitudes = data?.data ?? []
  // De todas las páginas, y solo donde se ven las pendientes.
  const vencidas = estado === null || estado === 'pendiente' ? data?.renunciasAceptadasPorElPlazo ?? 0 : 0

  const verRespaldo = async (s: SolicitudAccion) => {
    try {
      const blob = await solicitudesAccionService.documento(s.id)
      if (!abrirOGuardarArchivo(blob, s.documento_nombre)) {
        notificar.aviso('El navegador bloqueó la pestaña', 'El respaldo se descargó.')
      }
    } catch (e) {
      notificar.error('No se pudo abrir el respaldo', getApiErrorMessage(e))
    }
  }

  const accionesDe = (s: SolicitudAccion) => accionesDeLaSolicitud(s, {
    puedePreparar,
    onVerRespaldo: verRespaldo,
    onPreparar: (sol) => confirmar({
      title: 'Preparar la acción',
      message: `Se prepara en borrador la acción que atiende ${sol.folio}, con sus fechas y su referencia. `
        + 'La revisa y la corrige en la bandeja antes de suscribirla.',
      confirmLabel: 'Preparar',
      onConfirm: () => preparar.mutate(sol.id),
    }),
    onRechazar: setRechazando,
  })

  const columnas = getSolicitudesDelPortalColumns({ accionesDe })

  return (
    <Stack gap="md">
      <Toolbar actions={<Text size="sm" c="dimmed">{plural(data?.total ?? 0, 'solicitud', 'solicitudes')}</Text>}>
        <Select
          label="Estado"
          placeholder="Todas"
          data={ESTADOS}
          value={estado}
          onChange={(v) => { setEstado(v as EstadoSolicitudAccion | null); setPagina(1) }}
          clearable
          {...contained}
          style={{ minWidth: 220 }}
        />
      </Toolbar>

      {vencidas > 0 && (
        <Alert variant="light" color="amber" icon={<IconInfoCircle size={16} />}>
          {vencidas === 1
            ? 'Una renuncia lleva más de 15 días sin respuesta: se tiene por aceptada. Prepare la acción.'
            : `${vencidas} renuncias llevan más de 15 días sin respuesta: se tienen por aceptadas. Prepare sus acciones.`}
        </Alert>
      )}

      <DataState
        loading={isLoading}
        error={error}
        errorTitle="No se pudieron cargar las solicitudes del portal"
        onRetry={refetch}
        empty={!solicitudes.length}
        page={pagina}
        emptyProps={{
          icon: IconInbox,
          title: 'Sin solicitudes',
          // Las piden los servidores desde su portal: aquí solo cabe mirar las demás.
          description: estado === 'pendiente'
            ? 'No hay solicitudes del portal esperando. Las ya atendidas están en el filtro «Estado».'
            : 'No hay solicitudes en ese estado. Elija otro en el filtro «Estado».',
        }}
      >
        <SgthTable
          {...PAGINACION_ES}
          records={solicitudes}
          columns={columnas}
          totalRecords={data?.total ?? 0}
          recordsPerPage={POR_PAGINA}
          page={pagina}
          onPageChange={setPagina}
          minHeight={160}
        />
      </DataState>

      <MotivoModal
        opened={rechazando !== null}
        onClose={() => setRechazando(null)}
        title={`Rechazar ${rechazando?.folio ?? 'la solicitud'}`}
        descripcion="El servidor ve el motivo en su portal."
        confirmLabel="Rechazar"
        destructiva
        cargando={rechazar.isPending}
        onConfirm={(motivo) => {
          if (!rechazando) return
          rechazar.mutate({ id: rechazando.id, motivo }, { onSuccess: () => setRechazando(null) })
        }}
      />
    </Stack>
  )
}
