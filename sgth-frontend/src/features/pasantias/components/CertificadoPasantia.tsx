'use client'

import { useState } from 'react'
import { Alert, Button, Group, Stack, Text } from '@mantine/core'
import { IconAlertTriangle, IconCertificate, IconDownload } from '@tabler/icons-react'
import { DataState, StatusBadge, TableActions } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import { useCertificado, useDescargarCertificado } from '../hooks/useCertificado'
import type { EstadoPasantia } from '../services/tiposPasantia'
import { EmitirCertificadoModal } from './EmitirCertificadoModal'

interface Props {
  pasantiaId: number
  estado: EstadoPasantia
  puedeGestionar: boolean
}

/**
 * El certificado de culminación o la constancia de horas
 * (docs/diseno-pasantias.md, 6.7): qué corresponde, el botón para emitirlo y
 * lo ya emitido, cada uno con su código de verificación. Lo emite Talento
 * Humano; quien ve la pasantía lo descarga.
 */
export function CertificadoPasantia({ pasantiaId, estado, puedeGestionar }: Props) {
  const habilitado = estado === 'finalizada' || estado === 'terminada'
  const { data, isLoading, error, refetch } = useCertificado(pasantiaId, habilitado)
  const descargar = useDescargarCertificado(pasantiaId)
  const [emitiendo, setEmitiendo] = useState(false)

  if (!habilitado) {
    return <Text size="sm" c="dimmed">Se emite cuando la pasantía se cierra o se termina antes de tiempo.</Text>
  }

  // Sin nadie al frente de Talento Humano no se emite: el papel saldría con
  // la firma sin nombre (el backend lo rechaza igual).
  const sinFirmante = !!data?.tipo && data.firmante.nombre === null

  return (
    <DataState loading={isLoading} error={error} onRetry={refetch} empty={!data}>
      {data && (
        <Stack gap="sm">
          {data.tipo ? (
            // Que el texto baje de renglón: en el teléfono la etiqueta se cortaba.
            <Group gap="xs">
              <StatusBadge tone={data.tipo === 'certificado' ? 'success' : 'info'}>{data.titulo}</StatusBadge>
              <Text size="sm" c="dimmed">{data.motivo}</Text>
            </Group>
          ) : (
            <Text size="sm" c="dimmed">{data.motivo}</Text>
          )}

          {/* Ámbar: queda esperando a que alguien complete el organigrama. */}
          {sinFirmante && (
            <Alert
              color={SEMANTIC_COLOR.warning}
              variant="light"
              icon={<IconAlertTriangle size={16} />}
              title="Hoy no hay quien firme por Talento Humano"
            >
              {data.firmante.motivo ? `${data.firmante.motivo} ` : ''}
              Se podrá emitir cuando el organigrama tenga a quien dirige la unidad o a quien la subroga.
            </Alert>
          )}

          {data.emisiones.map((e) => (
            <Group key={e.id} justify="space-between" wrap="nowrap" gap="sm">
              <Stack gap={0} style={{ minWidth: 0 }}>
                <Text size="sm" fw={500}>{e.titulo} · {e.codigo}</Text>
                <Text size="xs" c="dimmed" truncate>
                  {e.tipo === 'certificado' ? 'Emitido' : 'Emitida'} el {formatFecha(e.emitido_en.slice(0, 10))}
                  {e.emitido_por ? ` por ${e.emitido_por}` : ''} · {e.horas} horas
                </Text>
              </Stack>
              <TableActions actions={[{ label: 'Descargar', icon: <IconDownload size={14} />, onClick: () => descargar.mutate(e) }]} />
            </Group>
          ))}

          {puedeGestionar && data.tipo && !sinFirmante && (
            <Group>
              <Button
                size="xs"
                variant={data.emisiones.length > 0 ? 'default' : 'light'}
                leftSection={<IconCertificate size={14} />}
                onClick={() => setEmitiendo(true)}
              >
                {data.emisiones.length > 0 ? 'Emitir de nuevo'
                  : data.tipo === 'certificado' ? 'Emitir el certificado' : 'Emitir la constancia'}
              </Button>
            </Group>
          )}

          {emitiendo && <EmitirCertificadoModal pasantiaId={pasantiaId} datos={data} onClose={() => setEmitiendo(false)} />}
        </Stack>
      )}
    </DataState>
  )
}
