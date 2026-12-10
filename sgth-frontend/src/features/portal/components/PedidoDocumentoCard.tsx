'use client'

import { Alert, Button, Group, Paper, Stack, Text } from '@mantine/core'
import { IconEye, IconUpload, IconX } from '@tabler/icons-react'
import { StatusBadge, confirmar } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { TONO_PEDIDO } from '../constants/misDocumentosIdentidad'
import { useMisDocumentosIdentidadMutations } from '../hooks/useMisDocumentosIdentidad'
import type { PedidoDocumento } from '../services/misDocumentosIdentidadService'

interface Props {
  pedido: PedidoDocumento
  onEntregar: (pedido: PedidoDocumento) => void
}

/**
 * Un documento que Talento Humano le pide (diseño, 6.2): en qué está y lo que
 * puede hacer. Si se lo rechazaron, el motivo; puede volver a subirlo
 * mientras la campaña siga abierta (D6).
 */
export function PedidoDocumentoCard({ pedido, onEntregar }: Props) {
  const { retirar, verArchivo } = useMisDocumentosIdentidadMutations()
  const { entrega, estado } = pedido
  const verible = entrega && entrega.archivos_disponibles && entrega.estado !== 'validada'

  const pedirRetiro = () => entrega && confirmar({
    title: 'Retirar la entrega',
    message: 'Talento Humano ya no la revisará. Después puede volver a subir el documento.',
    confirmLabel: 'Retirar',
    destructiva: true,
    onConfirm: () => retirar.mutate(entrega.id),
  })

  return (
    <Paper withBorder radius="md" p="md">
      <Stack gap="xs">
        <Group justify="space-between" gap="sm">
          <Text fw={600}>{pedido.tipo_documento_etiqueta}</Text>
          <StatusBadge tone={TONO_PEDIDO[estado]}>{pedido.estado_etiqueta}</StatusBadge>
        </Group>

        {pedido.campana
          ? (
            <>
              <Text size="sm" c="dimmed">
                {pedido.campana.nombre} · hasta el {formatFecha(pedido.campana.cierra_el)}
              </Text>
              {pedido.campana.instrucciones && <Text size="sm">{pedido.campana.instrucciones}</Text>}
            </>
          )
          : <CedulaFueraDeCampana pedido={pedido} />}

        {estado === 'rechazado' && entrega?.motivo_rechazo && (
          <Alert variant="light" color="red" p="xs">
            Talento Humano la rechazó: {entrega.motivo_rechazo.replace(/\.$/, '')}. Puede subirla otra vez.
          </Alert>
        )}
        {estado === 'por_validar' && entrega && (
          <Text size="sm">La envió el {formatFecha(entrega.created_at)}. Talento Humano la revisará y aquí verá el resultado.</Text>
        )}
        {estado === 'entregado' && <Text size="sm">Ya está en su expediente.</Text>}

        <Group gap="sm" mt={4}>
          {pedido.puede_entregar && (
            <Button size="xs" leftSection={<IconUpload size={14} />} onClick={() => onEntregar(pedido)}>
              {estado === 'rechazado' ? 'Volver a subir' : pedido.campana ? 'Subir' : 'Actualizar mi cédula'}
            </Button>
          )}
          {verible && (
            <Button size="xs" variant="default" leftSection={<IconEye size={14} />} loading={verArchivo.isPending}
              onClick={() => verArchivo.mutate({ id: entrega.id, cara: 'archivo', nombre: entrega.archivo_nombre })}>
              {entrega.tiene_reverso ? 'Ver el frente' : 'Ver lo que envió'}
            </Button>
          )}
          {verible && entrega.tiene_reverso && (
            <Button size="xs" variant="default" leftSection={<IconEye size={14} />} loading={verArchivo.isPending}
              onClick={() => verArchivo.mutate({ id: entrega.id, cara: 'reverso', nombre: 'reverso.jpg' })}>
              Ver el reverso
            </Button>
          )}
          {entrega?.puede_retirar && (
            <Button size="xs" variant="subtle" color="red" leftSection={<IconX size={14} />}
              loading={retirar.isPending} onClick={pedirRetiro}>
              Retirar
            </Button>
          )}
        </Group>
      </Stack>
    </Paper>
  )
}

/**
 * Sin campaña: por qué puede actualizar su cédula por su cuenta (D2) — le
 * falta, no tiene fecha, caducó o caduca en 60 días.
 */
function CedulaFueraDeCampana({ pedido }: { pedido: PedidoDocumento }) {
  const fuera = pedido.fuera_de_campana
  if (!fuera) return null

  return (
    <Text size="sm">
      {fuera.mensaje}
      {fuera.caduca_el && (fuera.motivo === 'caducada'
        ? ` Caducó el ${formatFecha(fuera.caduca_el)}.`
        : ` Caduca el ${formatFecha(fuera.caduca_el)}.`)}
      {pedido.estado === 'pendiente' && ' Puede subir la vigente aquí, sin esperar a que Talento Humano la pida.'}
    </Text>
  )
}
