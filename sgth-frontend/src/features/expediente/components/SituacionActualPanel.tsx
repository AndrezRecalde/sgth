'use client'

import { Alert, Skeleton, Text } from '@mantine/core'
import { IconAlertTriangle } from '@tabler/icons-react'
import { DetailList, SectionHeading, type DetailItem } from '@/components/ui'
import { getApiErrorMessage } from '@/types/api'
import { formatFecha } from '@/lib/fecha'
import { useServidor } from '../hooks/useServidor'
import { BloqueDetalle } from './BloqueDetalle'
import { partidaDelVinculo } from '../utils/partidaPorModalidad'

interface Props {
  servidorId: number
  /** Por defecto «Situación actual». En subrogaciones se muestran dos: la del
   *  subrogante y la del titular, y cada una necesita su rótulo.
   *
   *  En minúsculas desde que el rótulo es un `SectionHeading` —un h3— y no un
   *  `Text` en negrita: las versalitas venían de imitar el formulario impreso y
   *  como encabezado se leen a gritos. */
  titulo?: string
  /** Oculta identidad y papeleta: útil cuando ya se ve en otra parte. */
  soloVinculo?: boolean
  /** Muestra hasta cuándo va el vínculo: la adenda puede cambiarlo (fase 4.2). */
  conPlazo?: boolean
  /** Muestra el lugar de trabajo: el cambio de lugar del obrero lo mueve (fase 4.3). */
  conLugar?: boolean
}

/**
 * Situación actual del servidor, en solo lectura: es el bloque izquierdo del
 * documento de Acción de Personal. Se lee del expediente en vez de pedirlo en
 * el formulario — son datos que ya existen y que nadie debería re-teclear.
 */
export function SituacionActualPanel({
  servidorId, titulo = 'Situación actual', soloVinculo = false, conPlazo = false, conLugar = false,
}: Props) {
  const { data: servidor, isLoading, error } = useServidor(servidorId)

  if (isLoading) return <Skeleton height={190} radius="md" />

  if (error || !servidor) {
    return (
      <Alert
        variant="light"
        color="red"
        icon={<IconAlertTriangle size={16} />}
        title="No se pudo leer la situación actual"
      >
        <Text size="sm">
          {getApiErrorMessage(error, 'No se pudo consultar el expediente del servidor.')}{' '}
          No quiere decir que no tenga vínculo: no se pudo consultar. El
          documento impreso toma estos datos de la acción, no de aquí.
        </Text>
      </Alert>
    )
  }

  const s = servidor
  const contrato = s.contrato_vigente ?? null
  const puesto = contrato?.puesto ?? s.puesto ?? null
  const sinVinculo = !contrato

  const nombres = [s.nombre, s.segundo_nombre].filter(Boolean).join(' ')
  const apellidos = [s.apellido, s.segundo_apellido].filter(Boolean).join(' ')

  // Solo se llega aquí con contrato vigente —sin él se muestra el aviso de
  // abajo—, así que la R.M.U. es siempre la suya: lo que el servidor cobra
  // hoy. El `rmu` del puesto es el de la escala del grupo ocupacional, que es
  // otra cosa y no tiene por qué coincidir.
  const rmu = contrato?.remuneracion
  const rmuFmt = rmu != null ? `$ ${Number(rmu).toFixed(2)}` : null

  // Pares etiqueta/valor: `DetailList`, como el resto de detalles (regla 06).
  // Era un `Campo` propio con la etiqueta en mayúsculas, y la situación
  // actual se veía distinta de cualquier otro detalle del sistema.
  const items: DetailItem[] = [
    ...(soloVinculo
      ? [{ label: 'Servidor', value: `${apellidos} ${nombres}`.trim(), ancho: true }]
      : [
          { label: 'Apellidos', value: apellidos },
          { label: 'Nombres', value: nombres },
          { label: 'Cédula', value: s.cedula },
          { label: 'Papeleta de votación', value: s.numero_papeleta_votacion },
        ]),
    ...(sinVinculo
      ? []
      : [
          {
            label: 'Unidad administrativa',
            value: contrato?.unidad_administrativa?.nombre ?? s.unidad_administrativa?.nombre,
            ancho: true,
          },
          { label: 'Puesto', value: puesto?.cargo?.nombre, ancho: true },
          { label: 'R.M.U.', value: rmuFmt },
          { label: 'Partida presupuestaria', value: partidaDelVinculo(contrato) },
          ...(conLugar ? [{ label: 'Lugar de trabajo', value: contrato?.lugar_trabajo, ancho: true }] : []),
          ...(conPlazo
            ? [{
                label: 'Plazo',
                value: contrato?.fecha_fin ? `Hasta el ${formatFecha(contrato.fecha_fin)}` : 'Sin plazo',
                ancho: true,
              }]
            : []),
        ]),
  ]

  return (
    <BloqueDetalle hundido>
      <SectionHeading title={titulo} mb="xs" />
      <DetailList items={items} columnas={2} />
      {sinVinculo && (
        // Un ingreso no tiene situación previa que comparar. Mostrar unidad,
        // puesto y R.M.U. en blanco haría pensar que faltan datos por leer.
        <Text size="sm" c="dimmed" mt="sm">
          Sin vínculo laboral vigente — no hay situación previa que comparar.
        </Text>
      )}
    </BloqueDetalle>
  )
}
