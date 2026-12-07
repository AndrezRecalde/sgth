'use client'

import { Stack, Text } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { formatFecha } from '@/lib/fecha'
import { useAnotarSalidaIess } from '../hooks/useAccionesPasantia'
import { salidaIessSchema, type SalidaIessFormData } from '../schemas/pasantia.schema'
import type { Pasantia } from '../services/tiposPasantia'
import { CampoFecha } from './CampoFecha'

const CAMPOS = Object.keys(salidaIessSchema.shape)

/**
 * La fecha del aviso de salida del IESS de una pasantía del Ministerio del
 * Trabajo, ya cerrada o terminada. Ese aviso se da después del último día, y
 * una pasantía cerrada ya no se corrige (revisión del #768).
 */
export function SalidaIessModal({ pasantia, onClose }: { pasantia: Pasantia; onClose: () => void }) {
  const anotar = useAnotarSalidaIess(pasantia.id)
  const { control, handleSubmit, setError, formState: { errors } } = useForm<SalidaIessFormData>({
    resolver: zodResolver(salidaIessSchema),
    defaultValues: { iess_salida: pasantia.iess_salida ?? '' },
  })
  const { contexto } = useCamposObligatorios(salidaIessSchema, control)

  const enviar = (v: SalidaIessFormData) =>
    anotar.mutateAsync(v.iess_salida).then(onClose).catch((e) => erroresAlFormulario(e, setError, CAMPOS, null))

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Salida del IESS"
      onSubmit={handleSubmit(enviar)}
      submitLabel="Guardar la fecha"
      submitting={anotar.isPending}
    >
      <CamposObligatorios value={contexto}>
        <Stack gap="sm">
          <Text size="sm" c="dimmed">
            La fecha en que se dio el aviso de salida del estudiante al IESS.
            {pasantia.iess_entrada ? ` La entrada se avisó el ${formatFecha(pasantia.iess_entrada)}.` : ''}
          </Text>
          <CampoFecha control={control} name="iess_salida" label="Aviso de salida del IESS" error={errors.iess_salida?.message} pasada />
        </Stack>
      </CamposObligatorios>
    </FormModal>
  )
}
