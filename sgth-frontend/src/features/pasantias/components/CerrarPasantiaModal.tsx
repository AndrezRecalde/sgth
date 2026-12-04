'use client'

import { Alert, List, Stack, Text } from '@mantine/core'
import { IconAlertTriangle, IconCircleCheck, IconLock } from '@tabler/icons-react'
import { DataState, FormModal } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useCerrarPasantia, useRevisionCierre } from '../hooks/useCierre'
import type { Pasantia } from '../services/tiposPasantia'

/**
 * Cerrar la pasantía en su fin (docs/diseno-pasantias.md, 6.7). Antes enseña
 * lo que lo impide —la evaluación del tutor, los meses sin confirmar— y lo que
 * conviene saber: con menos del 80 % se entregará la constancia de horas.
 */
export function CerrarPasantiaModal({ pasantia, onClose }: { pasantia: Pasantia; onClose: () => void }) {
  const { data: revision, isLoading, error, refetch } = useRevisionCierre(pasantia.id, true)
  const cerrar = useCerrarPasantia(pasantia.id)

  const enviar = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    cerrar.mutateAsync().then(onClose).catch(() => refetch())
  }

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Cerrar la pasantía"
      onSubmit={enviar}
      submitLabel="Cerrar la pasantía"
      submitting={cerrar.isPending}
      submitDisabled={!revision?.puede_cerrar}
    >
      <DataState loading={isLoading} error={error} onRetry={refetch} empty={!revision}>
        {revision && (
          <Stack gap="sm">
            {revision.bloqueos.length > 0 && (
              <Alert color={SEMANTIC_COLOR.danger} icon={<IconLock size={18} />} title="Todavía no se puede cerrar">
                <List size="sm">{revision.bloqueos.map((b) => <List.Item key={b}>{b}</List.Item>)}</List>
              </Alert>
            )}
            {revision.avisos.length > 0 && (
              <Alert color={SEMANTIC_COLOR.warning} icon={<IconAlertTriangle size={18} />} title="Conviene revisar">
                <List size="sm">{revision.avisos.map((a) => <List.Item key={a}>{a}</List.Item>)}</List>
              </Alert>
            )}
            {revision.puede_cerrar && (
              <Alert color={SEMANTIC_COLOR.success} icon={<IconCircleCheck size={18} />} title="Lista para cerrar">
                <Text size="sm">
                  {revision.resumen.horas} horas y {revision.resumen.porcentaje ?? '—'} % de asistencia. Se entregará{' '}
                  {revision.documento === 'certificado' ? 'el certificado de culminación' : 'la constancia de horas cumplidas'}.
                  Después de cerrar, la asistencia y la evaluación ya no cambian.
                </Text>
              </Alert>
            )}
          </Stack>
        )}
      </DataState>
    </FormModal>
  )
}
