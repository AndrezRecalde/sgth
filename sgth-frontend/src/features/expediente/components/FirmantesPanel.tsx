'use client'

import { Alert, Button, Card, SimpleGrid, Skeleton, Stack, Text } from '@mantine/core'
import { IconAlertTriangle, IconInfoCircle, IconRefresh } from '@tabler/icons-react'
import { useFirmantesVigentes } from '../hooks/useFirmantes'
import { getApiErrorMessage, type FirmanteVigente } from '@/types/api'
import { SectionHeading, StatusBadge } from '@/components/ui'

function nombre(s?: { nombre?: string | null; apellido?: string | null } | null): string {
  if (!s) return '—'
  return [s.apellido, s.nombre].filter(Boolean).join(' ') || '—'
}

function Tarjeta({ firmante }: { firmante: FirmanteVigente }) {
  return (
    <Card withBorder radius="md" padding="sm">
      {/* El rol es el título de la tarjeta: `SectionHeading`, un encabezado de
          verdad, y no un `Text` en mayúsculas (regla 06). */}
      <SectionHeading
        title={firmante.etiqueta}
        mb={0}
        action={firmante.subrogado ? <StatusBadge>Subrogado</StatusBadge> : undefined}
      />

      <Text size="sm" fw={500} mt={6}>
        {firmante.resuelto ? nombre(firmante.servidor) : 'Sin resolver'}
      </Text>
      <Text size="xs" c="dimmed">{firmante.cargo}</Text>

      {firmante.unidad && (
        <Text size="xs" c="dimmed" mt={4}>
          Unidad: {firmante.unidad.nombre}
        </Text>
      )}

      {!firmante.resuelto && (
        <Alert
          variant="light"
          color="amber"
          icon={<IconAlertTriangle size={14} />}
          mt="xs"
          p="xs"
        >
          <Text size="xs">{firmante.motivo_sin_resolver}</Text>
        </Alert>
      )}
    </Card>
  )
}

/**
 * Quiénes firmarán la Acción de Personal. Se muestra antes de suscribir para
 * que Talento Humano vea qué nombres quedarán impresos: al suscribir se sellan
 * en la acción y ya no cambian, aunque después rote la autoridad.
 */
export function FirmantesPanel({ compacto = false }: { compacto?: boolean }) {
  const { data: firmantes = [], isLoading, error, refetch } = useFirmantesVigentes()

  if (isLoading) {
    return (
      <SimpleGrid cols={{ base: 1, sm: 2 }}>
        <Skeleton height={110} radius="md" />
        <Skeleton height={110} radius="md" />
      </SimpleGrid>
    )
  }

  /**
   * El error se pinta. Antes se ignoraba, y como `firmantes` cae a `[]` la
   * rejilla salía vacía sin más: dentro del formulario, debajo de «Firmarán este
   * documento», eso se lee como «no firma nadie», que es lo contrario de lo que
   * pasa —no se pudo consultar quién—.
   */
  if (error) {
    return (
      <Alert
        variant="light"
        color="red"
        icon={<IconAlertTriangle size={16} />}
        title="No se pudo consultar quién firmará"
      >
        <Stack gap="xs" align="flex-start">
          <Text size="sm">
            {getApiErrorMessage(error, 'No se pudo leer el organigrama.')} No
            quiere decir que la acción no tenga firmantes: al suscribirla se
            toman del organigrama y se sellan dentro de ella.
          </Text>
          <Button
            size="compact-xs"
            variant="light"
            leftSection={<IconRefresh size={14} />}
            onClick={() => refetch()}
          >
            Reintentar
          </Button>
        </Stack>
      </Alert>
    )
  }

  const sinResolver = firmantes.filter((f) => !f.resuelto)

  return (
    <>
      {!compacto && (
        <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />} mb="md">
          Los firmantes salen del organigrama: son los jefes de la unidad de
          Talento Humano y de la máxima autoridad. Para cambiarlos se cambia el
          organigrama, no hay designación aparte. Al suscribir una acción, estos
          datos se copian dentro de ella y ya no cambian.
        </Alert>
      )}

      <SimpleGrid cols={{ base: 1, sm: 2 }}>
        {firmantes.map((f) => <Tarjeta key={f.rol_firma} firmante={f} />)}
      </SimpleGrid>

      {sinResolver.length > 0 && !compacto && (
        <Alert variant="light" color="amber" icon={<IconAlertTriangle size={16} />} mt="md">
          Los documentos saldrán con el cargo pero sin nombre mientras esto no se
          resuelva. Se corrige en Estructura → Unidades, marcando la unidad
          correspondiente y asegurando que su puesto de jefatura esté ocupado.
        </Alert>
      )}
    </>
  )
}
