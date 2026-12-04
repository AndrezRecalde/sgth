'use client'

import { Stack } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormProvider, useForm } from 'react-hook-form'
import { FormModal, SectionHeading } from '@/components/ui'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useCorregirPasantia } from '../hooks/usePasantias'
import { practicaSchema, type PracticaData } from '../schemas/pasantia.schema'
import type { Pasantia } from '../services/tiposPasantia'
import { datosDeLaPractica } from '../utils/formulario'
import { CamposJornada } from './CamposJornada'
import { CamposPractica } from './CamposPractica'

const CAMPOS = Object.keys(practicaSchema.shape)

/**
 * Corrige la práctica mientras está registrada. Si cambia la unidad, el tutor
 * vuelve a ser el jefe de la nueva: lo dice el backend.
 */
export function CorregirPracticaModal({ pasantia, onClose }: { pasantia: Pasantia; onClose: () => void }) {
  const corregir = useCorregirPasantia(pasantia.id)
  const form = useForm<PracticaData>({
    resolver: zodResolver(practicaSchema),
    defaultValues: datosDeLaPractica(pasantia),
  })
  const { contexto } = useCamposObligatorios(practicaSchema, form.control)

  const enviar = (v: PracticaData) =>
    corregir.mutateAsync(v).then(onClose).catch((e) => erroresAlFormulario(e, form.setError, CAMPOS, 'No se pudo corregir la pasantía'))

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Corregir la práctica"
      onSubmit={form.handleSubmit(enviar)}
      submitLabel="Guardar cambios"
      submitting={corregir.isPending}
      size="xl"
    >
      <FormProvider {...form}>
        <CamposObligatorios value={contexto}>
          <Stack gap="md">
            <CamposPractica actual={pasantia} />
            <SectionHeading title="En el GADPE" mb={0} />
            <CamposJornada conSalidaIess />
          </Stack>
        </CamposObligatorios>
      </FormProvider>
    </FormModal>
  )
}
