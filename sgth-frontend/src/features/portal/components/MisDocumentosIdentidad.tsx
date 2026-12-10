'use client'

import { useState } from 'react'
import { Button, Group, Paper, Stack, Text } from '@mantine/core'
import { IconDownload } from '@tabler/icons-react'
import { DataState, SectionCard } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { PARA_QUE_SE_PIDEN } from '../constants/misDocumentosIdentidad'
import { useMisDocumentosIdentidad, useMisDocumentosIdentidadMutations } from '../hooks/useMisDocumentosIdentidad'
import type { PedidoDocumento } from '../services/misDocumentosIdentidadService'
import { EntregaDocumentoModal } from './EntregaDocumentoModal'
import { PedidoDocumentoCard } from './PedidoDocumentoCard'

/**
 * La pestaña «Documentos» de «Mi perfil»
 * (docs/diseno-actualizacion-documentos-identidad.md, 6.2): lo que Talento
 * Humano le pide —la cédula, la papeleta o las dos— y lo que ya está en su
 * expediente. Nada de lo que entrega cuenta hasta que Talento Humano lo valida.
 */
export function MisDocumentosIdentidad() {
  const { data, isLoading, error, refetch } = useMisDocumentosIdentidad()
  const { descargar } = useMisDocumentosIdentidadMutations()
  const [entregando, setEntregando] = useState<PedidoDocumento | null>(null)
  const pedidos = data?.pedidos ?? []
  const vigentes = data?.vigentes ?? []

  return (
    <Stack gap="lg">
      <Text size="sm" c="dimmed">{PARA_QUE_SE_PIDEN}</Text>

      <DataState loading={isLoading} error={error} errorTitle="No se pudieron cargar sus documentos"
        onRetry={() => void refetch()}>
        <Stack gap="lg">
          <SectionCard title="Por entregar"
            description="Lo que Talento Humano le pide y, si hace falta, su cédula para mantenerla al día.">
            {pedidos.length
              ? (
                <Stack gap="sm">
                  {pedidos.map((p) => (
                    <PedidoDocumentoCard key={p.tipo_documento} pedido={p} onEntregar={setEntregando} />
                  ))}
                </Stack>
              )
              : <Text size="sm" c="dimmed">Talento Humano no le pide ningún documento ahora, y su cédula está al día.</Text>}
          </SectionCard>

          <SectionCard title="En su expediente" description="Su cédula y su papeleta más recientes, tal como las archivó Talento Humano.">
            {vigentes.length
              ? (
                <Stack gap="sm">
                  {vigentes.map((d) => (
                    <Paper key={d.id} withBorder radius="md" p="sm">
                      <Group justify="space-between" gap="sm">
                        <div>
                          <Text size="sm" fw={500}>{d.tipo_documento_etiqueta}</Text>
                          <Text size="xs" c="dimmed">
                            Archivada el {formatFecha(d.created_at)}
                            {d.fecha_vencimiento ? ` · caduca el ${formatFecha(d.fecha_vencimiento)}` : ''}
                          </Text>
                        </div>
                        <Button size="xs" variant="default" leftSection={<IconDownload size={14} />}
                          onClick={() => descargar.mutate({ id: d.id, nombre: d.nombre_archivo })}>
                          Descargar
                        </Button>
                      </Group>
                    </Paper>
                  ))}
                </Stack>
              )
              : <Text size="sm" c="dimmed">Todavía no hay una cédula ni una papeleta en su expediente.</Text>}
          </SectionCard>
        </Stack>
      </DataState>

      <EntregaDocumentoModal pedido={entregando} onClose={() => setEntregando(null)} />
    </Stack>
  )
}
