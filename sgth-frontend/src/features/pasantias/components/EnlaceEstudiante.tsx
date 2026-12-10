'use client'

import { Button, CopyButton, Group, Stack, Text, TextInput } from '@mantine/core'
import { IconCheck, IconCopy, IconLink, IconLinkOff, IconRefresh } from '@tabler/icons-react'
import { confirmar, DataState } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { formatFecha } from '@/lib/fecha'
import { useCambiarEnlace, useEnlaceEstudiante } from '../hooks/useEnlaceEstudiante'

/**
 * El enlace personal del estudiante (docs/diseno-pasantias.md, 9.1), del lado
 * de Talento Humano: generarlo, copiarlo para enviárselo, cambiarlo por otro
 * si lo perdió o lo compartió, y anularlo. Solo lo ve quien gestiona las
 * pasantías: con el enlace se ve el avance sin iniciar sesión.
 */
export function EnlaceEstudiante({ pasantiaId }: { pasantiaId: number }) {
  const { data, isLoading, error, refetch } = useEnlaceEstudiante(pasantiaId, true)
  const generar = useCambiarEnlace(pasantiaId, 'generar')
  const anular = useCambiarEnlace(pasantiaId, 'anular')

  if (data && !data.url) {
    return (
      <Stack gap="sm" align="flex-start">
        <Text size="sm" c="dimmed">Todavía no tiene enlace.</Text>
        <Button size="xs" variant="light" leftSection={<IconLink size={14} />} loading={generar.isPending} onClick={() => generar.mutate()}>
          Generar el enlace
        </Button>
      </Stack>
    )
  }

  return (
    <DataState loading={isLoading} error={error} onRetry={refetch} empty={!data}>
      {data?.url && (
        <Stack gap="sm">
          <Group gap="xs" wrap="nowrap">
            <TextInput
              value={data.url}
              readOnly
              aria-label="Enlace del estudiante"
              style={{ flex: 1, minWidth: 0 }}
              onFocus={(e) => e.currentTarget.select()}
            />
            <CopyButton value={data.url}>
              {({ copied, copy }) => (
                <Button size="xs" variant="light" leftSection={copied ? <IconCheck size={14} /> : <IconCopy size={14} />} onClick={copy}>
                  {copied ? 'Copiado' : 'Copiar'}
                </Button>
              )}
            </CopyButton>
          </Group>
          <Text size="xs" c="dimmed">
            Generado el {formatFecha(data.generado_en?.slice(0, 10))}{data.generado_por ? ` por ${data.generado_por}` : ''}.
            Quien lo tenga ve el avance: envíelo solo al estudiante.
          </Text>
          <Group gap="xs">
            <Button
              size="xs"
              variant="default"
              leftSection={<IconRefresh size={14} />}
              loading={generar.isPending}
              onClick={() => confirmar({
                title: 'Generar otro enlace',
                message: 'El enlace actual dejará de abrir. Hágalo si el estudiante lo perdió o lo compartió con alguien más, y envíele el nuevo.',
                confirmLabel: 'Generar otro',
                onConfirm: () => generar.mutate(),
              })}
            >
              Generar otro
            </Button>
            <Button
              size="xs"
              variant="subtle"
              color={SEMANTIC_COLOR.danger}
              leftSection={<IconLinkOff size={14} />}
              loading={anular.isPending}
              onClick={() => confirmar({
                title: 'Anular el enlace',
                message: 'El estudiante ya no podrá ver su avance ni bajar su certificado hasta que se genere otro.',
                confirmLabel: 'Anular',
                destructiva: true,
                onConfirm: () => anular.mutate(),
              })}
            >
              Anular
            </Button>
          </Group>
        </Stack>
      )}
    </DataState>
  )
}
