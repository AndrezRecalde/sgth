'use client'

import { useState } from 'react'
import { Alert, Button, Group, Stack, Text } from '@mantine/core'
import { IconArrowBackUp, IconBan, IconCheck, IconInfoCircle } from '@tabler/icons-react'
import {
  DataState, ModalFooter, MotivoModal, SectionHeading, SgthDrawer, SgthTable, StatusBadge,
} from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { formatFecha, formatFechaHora } from '@/lib/fecha'
import { useDesvinculacion, useMarcarPaso } from '../hooks/useDesvinculaciones'
import { EJEMPLO_NO_APLICA, ETIQUETA_PASO, TONO_PASO } from '../utils/estadoDesvinculacion'
import type { PasoDeLaDesvinculacion } from '../services/desvinculacionService'
import { DevolucionBienModal } from './DevolucionBienModal'
import { PagoDeLaSalida } from './DesvinculacionPagos'
import { BienesEnOlympo } from './BienesEnOlympo'
import { PrestamosSinDevolver } from './PrestamosSinDevolver'
import { BloqueDetalle } from './BloqueDetalle'
import { getBienesDeLaSalidaColumns } from './bienesDeLaSalida.columns'

interface Props {
  desvinculacionId: number | null
  onClose: () => void
}

/**
 * Los pasos de una desvinculación (fases 7.4a y 7.4b). Los que se leen de su
 * módulo —bienes, usuario, certificado, declaración— quedan hechos solos; la
 * liquidación y la indemnización, cuando el Director las confirma con su
 * cálculo, y la prohibición de reingreso sigue a la indemnización. Todo paso
 * puede no aplicar, con su motivo.
 *
 * Es el detalle de una fila de la lista, así que va en un cajón y no en un
 * modal (regla 06, paneles laterales): la lista sigue a la vista. Hasta el
 * 2026-12-02 era un modal sin pie, que solo se cerraba con la X.
 */
export function DesvinculacionDetalleDrawer({ desvinculacionId, onClose }: Props) {
  const { data, isLoading, error, refetch } = useDesvinculacion(desvinculacionId)
  const { hasPermiso } = useAuth()
  const esDirector = hasPermiso('registrar-accion-personal')
  const marcar = useMarcarPaso(desvinculacionId ?? 0)
  const [accion, setAccion] = useState<{ paso: PasoDeLaDesvinculacion; estado: 'hecho' | 'no_aplica' } | null>(null)
  const [aDevolver, setADevolver] = useState<{ asignacionId: number; bien: string } | null>(null)

  const cancelada = data?.estado === 'cancelada'
  // Para el aviso al confirmar la liquidación (D9).
  const pasoBienes = data?.pasos.find((x) => x.paso === 'bienes')
  const bienesPendientes = pasoBienes?.estado === 'pendiente' ? pasoBienes.detalle : null
  const columnasBienes = getBienesDeLaSalidaColumns({
    cancelada,
    onDevolver: (b) => setADevolver({ asignacionId: b.asignacion_id, bien: b.bien }),
  })

  return (
    <SgthDrawer
      opened={desvinculacionId !== null}
      onClose={onClose}
      title="Desvinculación"
      description={data?.servidor}
      ancho="lg"
    >
      <DataState loading={isLoading} error={error} errorTitle="No se pudo cargar la desvinculación" onRetry={refetch}>
        {data && (
          <Stack gap="sm">
            <Text size="sm" c="dimmed">
              Sale el {formatFecha(data.fecha_salida)} · {data.causal ?? 'Cese'}{data.acto ? ` · ${data.acto}` : ''}
              {data.tipo_nombramiento ? ` · ${data.tipo_nombramiento}` : ''}
            </Text>

            {cancelada && (
              <Alert variant="light" color="slate" icon={<IconInfoCircle size={16} />}>
                {data.motivo_cancelacion ?? 'Se canceló.'}
              </Alert>
            )}
            {data.estado === 'cerrada' && (
              <Alert variant="light" color="emerald" icon={<IconCheck size={16} />}>
                Completa desde el {formatFechaHora(data.cerrada_en)}: cada paso está hecho o no aplica.
              </Alert>
            )}

            {data.pasos.map((p) => {
              // Lo que se puede deshacer: el «no aplica» decidido, y la liquidación o
              // la indemnización ya registradas (las deshace el Director).
              const decidido = p.paso !== 'reingreso' && (
                (p.estado === 'no_aplica' && !!p.nota)
                || (p.estado === 'hecho' && (p.paso === 'vacaciones' || p.paso === 'indemnizacion'))
              )
              const puedeMarcarHecho = p.se_marca && (!p.lo_marca_el_director || esDirector)

              return (
                // El bloque del cajón y su título de sección, en vez del `Paper`
                // copiado a mano y un `Text` en negrita (regla 06).
                <BloqueDetalle key={p.paso}>
                  <Stack gap="xs">
                    <SectionHeading
                      title={p.etiqueta}
                      mb={0}
                      action={<StatusBadge tone={TONO_PASO[p.estado]}>{ETIQUETA_PASO[p.estado]}</StatusBadge>}
                    />
                    <Text size="xs" c="dimmed">{p.responsable}</Text>
                    <Text size="sm">{p.detalle}</Text>

                    {p.nota && (
                      <Text size="xs">
                        <b>Nota:</b> {p.nota}
                        {p.registrado_por ? ` — ${p.registrado_por}` : ''}
                        {p.registrado_en ? `, ${formatFechaHora(p.registrado_en)}` : ''}
                      </Text>
                    )}

                    <PagoDeLaSalida
                      desvinculacionId={data.id}
                      paso={p}
                      esDirector={esDirector}
                      abierta={!cancelada}
                      bienesPendientes={bienesPendientes}
                    />

                    {!!p.bienes?.length && (
                      <SgthTable records={p.bienes} columns={columnasBienes} idAccessor="asignacion_id" minHeight={0} />
                    )}

                    <PrestamosSinDevolver prestamos={p.prestamos ?? []} />

                    <BienesEnOlympo bienes={p.bienes_olympo ?? []} olympo={p.olympo} />

                    {!cancelada && (
                      <Group gap="xs">
                        {p.estado === 'pendiente' && p.se_marca && (
                          <Button
                            size="compact-xs"
                            variant="light"
                            leftSection={<IconCheck size={14} />}
                            disabled={!puedeMarcarHecho}
                            title={puedeMarcarHecho ? undefined : 'Lo marca el Director de Talento Humano'}
                            onClick={() => setAccion({ paso: p, estado: 'hecho' })}
                          >
                            Marcar como hecho
                          </Button>
                        )}
                        {p.estado === 'pendiente' && p.paso !== 'reingreso' && (
                          <Button
                            size="compact-xs"
                            variant="subtle"
                            color="slate"
                            leftSection={<IconBan size={14} />}
                            disabled={p.lo_marca_el_director && !esDirector}
                            onClick={() => setAccion({ paso: p, estado: 'no_aplica' })}
                          >
                            No aplica
                          </Button>
                        )}
                        {decidido && (
                          <Button
                            size="compact-xs"
                            variant="subtle"
                            color="slate"
                            leftSection={<IconArrowBackUp size={14} />}
                            disabled={p.lo_marca_el_director && !esDirector}
                            loading={marcar.isPending}
                            onClick={() => marcar.mutate({ paso: p.paso, estado: 'pendiente' })}
                          >
                            Volver a pendiente
                          </Button>
                        )}
                      </Group>
                    )}
                  </Stack>
                </BloqueDetalle>
              )
            })}
          </Stack>
        )}
      </DataState>

      <ModalFooter onCancel={onClose} cancelLabel="Cerrar" sinPrincipal />

      <MotivoModal
        opened={!!accion}
        onClose={() => setAccion(null)}
        title={accion?.estado === 'hecho' ? `${accion.paso.etiqueta}: hecho` : `${accion?.paso.etiqueta ?? ''}: no aplica`}
        descripcion={accion?.estado === 'hecho'
          ? 'Anote cómo se hizo: el documento, la fecha o el monto.'
          : 'Diga por qué este paso no corresponde a esta salida.'}
        etiqueta={accion?.estado === 'hecho' ? 'Cómo se hizo' : 'Por qué no aplica'}
        // Sin él salía el de omisión, «Por qué se realiza esta acción», que no
        // es lo que pide ninguna de las dos etiquetas. El de «no aplica», el de
        // su paso: uno solo hablaba de bienes en todos.
        placeholder={accion?.estado === 'hecho'
          ? 'Ej. Oficio GADPE-TH-2026-0145, del 12/12/2026'
          : accion ? EJEMPLO_NO_APLICA[accion.paso.paso] : undefined}
        confirmLabel={accion?.estado === 'hecho' ? 'Marcar como hecho' : 'No aplica'}
        cargando={marcar.isPending}
        onConfirm={(nota) => accion && marcar.mutate(
          { paso: accion.paso.paso, estado: accion.estado, nota },
          { onSuccess: () => setAccion(null) },
        )}
      />

      {desvinculacionId !== null && (
        <DevolucionBienModal desvinculacionId={desvinculacionId} bien={aDevolver} onClose={() => setADevolver(null)} />
      )}
    </SgthDrawer>
  )
}
