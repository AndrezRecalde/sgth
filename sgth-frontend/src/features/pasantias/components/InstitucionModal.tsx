'use client'

import { Grid, Select, Switch, TextInput } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { OPCIONES_TIPO_INSTITUCION } from '../constants/pasantias'
import { useGuardarInstitucion } from '../hooks/useInstituciones'
import { institucionSchema, type InstitucionFormData } from '../schemas/institucion.schema'
import type { InstitucionEducativa } from '../services/institucionesService'
import { UbicacionInstitucion } from './UbicacionInstitucion'

interface Props {
  opened: boolean
  /** La que se corrige; sin ella, una nueva. */
  institucion: InstitucionEducativa | null
  onClose: () => void
}

/** Una universidad, escuela politécnica, instituto o colegio del catálogo, de Ecuador o de afuera. */
export function InstitucionModal({ opened, institucion, onClose }: Props) {
  // Se monta al abrir: arranca con la elegida sin resetear desde un efecto.
  return opened ? <Formulario key={institucion?.id ?? 'nueva'} institucion={institucion} onClose={onClose} /> : null
}

function Formulario({ institucion, onClose }: { institucion: InstitucionEducativa | null; onClose: () => void }) {
  const contained = useContainedInput()
  const guardar = useGuardarInstitucion()

  const { control, register, handleSubmit, setError, setValue, formState: { errors } } = useForm<InstitucionFormData>({
    resolver: zodResolver(institucionSchema),
    // El tipo se omite en una nueva: lo elige quien registra.
    defaultValues: {
      nombre: institucion?.nombre ?? '',
      siglas: institucion?.siglas ?? '',
      ...(institucion ? { tipo: institucion.tipo } : {}),
      extranjera: institucion?.extranjera ?? false,
      pais: institucion?.extranjera ? institucion.pais : '',
      provincia_id: institucion?.provincia_id ?? null,
      canton_id: institucion?.canton_id ?? null,
      activa: institucion?.activa ?? true,
    },
  })
  const { obligatorio, contexto } = useCamposObligatorios(institucionSchema, control)

  const enviar = (v: InstitucionFormData) =>
    guardar
      .mutateAsync({
        id: institucion?.id,
        data: {
          nombre: v.nombre,
          siglas: v.siglas || null,
          tipo: v.tipo,
          pais: v.extranjera ? (v.pais ?? '').trim() : 'Ecuador',
          canton_id: v.extranjera ? null : (v.canton_id ?? null),
          activa: v.activa,
        },
      })
      .then(onClose)
      .catch((e) => erroresAlFormulario(e, setError, Object.keys(institucionSchema.shape), null))

  return (
    <FormModal
      opened
      onClose={onClose}
      title={institucion ? 'Corregir institución educativa' : 'Registrar institución educativa'}
      onSubmit={handleSubmit(enviar)}
      submitLabel={institucion ? 'Guardar cambios' : 'Registrar institución'}
      submitting={guardar.isPending}
    >
      <CamposObligatorios value={contexto}>
        <Grid>
          <Grid.Col span={12}>
            <TextInput
              label="Nombre"
              description="El nombre completo, como figura en el convenio o en el oficio."
              placeholder="Ej: Universidad Técnica Luis Vargas Torres de Esmeraldas"
              withAsterisk={obligatorio('nombre')}
              error={errors.nombre?.message}
              {...contained}
              {...register('nombre')}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Siglas" placeholder="Ej: UTLVTE" error={errors.siglas?.message} {...contained} {...register('siglas')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="tipo"
              control={control}
              render={({ field }) => (
                <Select
                  label="Tipo"
                  placeholder="Elija el tipo"
                  data={OPCIONES_TIPO_INSTITUCION}
                  allowDeselect={false}
                  withAsterisk={obligatorio('tipo')}
                  error={errors.tipo?.message}
                  {...contained}
                  value={field.value ?? null}
                  onChange={field.onChange}
                />
              )}
            />
          </Grid.Col>
          <UbicacionInstitucion control={control} setValue={setValue} errors={errors} />
          {institucion && (
            <Grid.Col span={12}>
              <Controller
                name="activa"
                control={control}
                render={({ field }) => (
                  <Switch
                    label="Activa"
                    description="Una institución desactivada no se ofrece al registrar convenios."
                    checked={field.value}
                    onChange={(e) => field.onChange(e.currentTarget.checked)}
                  />
                )}
              />
            </Grid.Col>
          )}
        </Grid>
      </CamposObligatorios>
    </FormModal>
  )
}
