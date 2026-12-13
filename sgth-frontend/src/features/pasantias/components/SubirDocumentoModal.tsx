'use client'

import { FileInput, Select, Stack, TextInput } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { OPCIONES_TIPO_DOCUMENTO_PASANTIA } from '../constants/pasantias'
import { useSubirDocumento } from '../hooks/useDocumentosPasantia'
import { subirDocumentoSchema, type SubirDocumentoFormData } from '../schemas/pasantia.schema'
import type { Pasantia } from '../services/tiposPasantia'

const CAMPOS = Object.keys(subirDocumentoSchema.shape)

/** Sube un documento. Arranca con el primero que falta de la lista (D8). */
export function SubirDocumentoModal({ pasantia, onClose }: { pasantia: Pasantia; onClose: () => void }) {
  const contained = useContainedInput()
  const subir = useSubirDocumento(pasantia.id)
  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<SubirDocumentoFormData>({
    resolver: zodResolver(subirDocumentoSchema),
    defaultValues: { tipo: pasantia.documentos_faltantes[0]?.tipo, observacion: '' },
  })
  const { obligatorio, contexto } = useCamposObligatorios(subirDocumentoSchema, control)

  const enviar = (v: SubirDocumentoFormData) =>
    subir.mutateAsync(v).then(onClose).catch((e) => erroresAlFormulario(e, setError, CAMPOS, null))

  return (
    <FormModal opened onClose={onClose} title="Subir documento" onSubmit={handleSubmit(enviar)} submitLabel="Subir" submitting={subir.isPending}>
      <CamposObligatorios value={contexto}>
        <Stack gap="sm">
          <Controller
            name="tipo"
            control={control}
            render={({ field }) => (
              <Select
                label="Documento"
                placeholder="Elija qué documento sube"
                data={OPCIONES_TIPO_DOCUMENTO_PASANTIA}
                allowDeselect={false}
                withAsterisk={obligatorio('tipo')}
                error={errors.tipo?.message}
                {...contained}
                value={field.value ?? null}
                onChange={(v) => field.onChange(OPCIONES_TIPO_DOCUMENTO_PASANTIA.find((o) => o.value === v)?.value)}
              />
            )}
          />
          <Controller
            name="archivo"
            control={control}
            render={({ field }) => (
              <FileInput
                label="Archivo"
                placeholder="PDF o imagen, hasta 10 MB"
                accept="application/pdf,image/jpeg,image/png"
                withAsterisk={obligatorio('archivo')}
                error={errors.archivo?.message}
                {...contained}
                value={field.value ?? null}
                onChange={field.onChange}
              />
            )}
          />
          <TextInput label="Observación" placeholder="Ej: Copia firmada por la institución" error={errors.observacion?.message} {...contained} {...register('observacion')} />
        </Stack>
      </CamposObligatorios>
    </FormModal>
  )
}
