'use client'

import { Stack, Text, Textarea } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { hoyIso } from '@/lib/fecha'
import { useTerminarConvenio } from '../hooks/useConvenios'
import { terminarConvenioSchema, type TerminarConvenioFormData } from '../schemas/convenio.schema'
import type { Convenio } from '../services/conveniosService'
import { CampoFecha } from './CampoFecha'

interface Props {
  convenio: Convenio | null
  onClose: () => void
}

/**
 * Da por terminado un convenio antes de su fin. Desde esa fecha deja de regir;
 * las pasantías que ya se registraron con él siguen.
 */
export function TerminarConvenioModal({ convenio, onClose }: Props) {
  return convenio ? <Formulario key={convenio.id} convenio={convenio} onClose={onClose} /> : null
}

function Formulario({ convenio, onClose }: { convenio: Convenio; onClose: () => void }) {
  const contained = useContainedInput()
  const terminar = useTerminarConvenio()

  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<TerminarConvenioFormData>({
    resolver: zodResolver(terminarConvenioSchema),
    defaultValues: { terminado_en: hoyIso(), motivo: '' },
  })
  const { obligatorio, contexto } = useCamposObligatorios(terminarConvenioSchema, control)

  const enviar = (v: TerminarConvenioFormData) =>
    terminar
      .mutateAsync({ id: convenio.id, ...v })
      .then(onClose)
      .catch((e) => erroresAlFormulario(e, setError, Object.keys(terminarConvenioSchema.shape), null))

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Dar por terminado el convenio"
      onSubmit={handleSubmit(enviar)}
      submitLabel="Terminar convenio"
      submitting={terminar.isPending}
      destructiva
    >
      <CamposObligatorios value={contexto}>
        <Stack gap="sm">
          <Text size="sm">
            El convenio N.º <b>{convenio.numero}</b> con {convenio.institucion} deja de regir desde la fecha que
            elija. Después ya no se puede cambiar.
          </Text>
          <CampoFecha control={control} name="terminado_en" label="Terminado desde" error={errors.terminado_en?.message} />
          <Textarea
            label="Motivo"
            placeholder="Ej: la institución cerró la carrera"
            withAsterisk={obligatorio('motivo')}
            autosize
            minRows={2}
            error={errors.motivo?.message}
            {...contained}
            {...register('motivo')}
          />
        </Stack>
      </CamposObligatorios>
    </FormModal>
  )
}
