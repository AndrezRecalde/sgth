'use client'

import { useState } from 'react'
import { Alert, Select, Stack, Text } from '@mantine/core'
import { IconBan, IconFileText, IconInbox, IconInfoCircle, IconPlayerPlay } from '@tabler/icons-react'
import type { DataTableColumn } from 'mantine-datatable'
import {
  DataState, MotivoModal, PAGINACION_ES, SgthTable, StatusBadge, TableActions, Toolbar, confirmar, notificar,
  type TableAction,
} from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { abrirOGuardarArchivo } from '@/lib/archivo'
import { formatFecha } from '@/lib/fecha'
import { plural } from '@/lib/plural'
import { getApiErrorMessage } from '@/types/api'
import { usePrepararSolicitud, useRechazarSolicitud, useSolicitudesAccion } from '../hooks/useSolicitudesAccion'
import { solicitudesAccionService } from '../services/solicitudesAccionService'
import { usePuedePrepararAcciones } from '../hooks/usePuedePrepararAccion'
import type { EstadoSolicitudAccion, SolicitudAccion } from '@/features/portal/services/misSolicitudesService'
import { TONO_SOLICITUD_ACCION } from '@/features/portal/utils/estadoSolicitudAccion'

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

  const nombre = (s: SolicitudAccion) => [s.servidor?.apellido, s.servidor?.nombre].filter(Boolean).join(' ') || '—'

  const columnas: DataTableColumn<SolicitudAccion>[] = [
    {
      accessor: 'servidor',
      title: 'Servidor',
      render: (s) => (
        <div>
          <Text size="sm" fw={500}>{nombre(s)}</Text>
          <Text size="xs" c="dimmed">{s.servidor?.cedula}</Text>
        </div>
      ),
    },
    {
      accessor: 'tipo',
      title: 'Solicitud',
      render: (s) => (
        <div>
          <Text size="sm">{s.tipo_etiqueta}{s.causal_etiqueta ? ` — ${s.causal_etiqueta}` : ''}</Text>
          <Text size="xs" c="dimmed">{s.folio} · presentada el {formatFecha(s.fecha_presentacion)}</Text>
        </div>
      ),
    },
    {
      accessor: 'fecha_desde',
      // Muestra el rango «del … al …»: «Desde» nombraba solo la mitad.
      title: 'Período',
      width: 170,
      render: (s) => (s.fecha_hasta ? `${formatFecha(s.fecha_desde)} al ${formatFecha(s.fecha_hasta)}` : formatFecha(s.fecha_desde)),
    },
    {
      accessor: 'estado',
      title: 'Estado',
      width: 230,
      render: (s) => (
        <div>
          <StatusBadge tone={TONO_SOLICITUD_ACCION[s.estado]}>{s.estado_etiqueta}</StatusBadge>
          {s.aceptada_por_el_plazo && (
            <Text size="xs" c="dimmed" mt={2}>Se tiene por aceptada (Reglamento a la LOSEP, Art. 102)</Text>
          )}
          {s.estado === 'rechazada' && s.motivo_rechazo && <Text size="xs" c="dimmed" mt={2}>{s.motivo_rechazo}</Text>}
          {s.accion && <Text size="xs" c="dimmed" mt={2}>Acción {s.accion.codigo_registro ?? 'en borrador'}</Text>}
        </div>
      ),
    },
    { accessor: 'acciones', title: '', width: 50, render: (s) => <TableActions actions={accionesDe(s)} /> },
  ]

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

/*
| Las acciones de una fila. Por el estado de la solicitud se deshabilitan; se
| esconden solo por permiso (regla 06). Antes «Preparar» y «Rechazar»
| desaparecían fuera de «pendiente», y se ofrecían en la solicitud propia de
| quien mira, que el backend rechaza: nadie tramita sus propios actos (TH 24),
| como en las demás pestañas (revisión de diseño, 2026-12-02).
*/
export function accionesDeLaSolicitud(
  s: SolicitudAccion,
  { puedePreparar, onVerRespaldo, onPreparar, onRechazar }: {
    puedePreparar: (servidorId?: number | null) => boolean
    onVerRespaldo: (s: SolicitudAccion) => void
    onPreparar: (s: SolicitudAccion) => void
    onRechazar: (s: SolicitudAccion) => void
  },
): TableAction[] {
  const atendible = s.estado === 'pendiente'
  const sinPermiso = !puedePreparar(s.servidor?.id ?? null)

  return [
    { label: 'Ver el respaldo', icon: <IconFileText size={14} />, onClick: () => onVerRespaldo(s) },
    {
      label: 'Preparar la acción',
      icon: <IconPlayerPlay size={14} />,
      disabled: !atendible,
      hidden: sinPermiso,
      onClick: () => onPreparar(s),
    },
    {
      label: 'Rechazar',
      icon: <IconBan size={14} />,
      color: 'red',
      // La que venció el plazo se tiene por aceptada (Reglamento a la LOSEP, Art. 102).
      disabled: !atendible || s.aceptada_por_el_plazo,
      hidden: sinPermiso,
      onClick: () => onRechazar(s),
    },
  ]
}
