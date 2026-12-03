'use client'

import { Grid, Select, Switch, TextInput } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useCantones } from '@/features/expediente/hooks/useCantones'
import { useProvincias } from '@/features/expediente/hooks/useProvincias'
import { OPCIONES_TIPO_INSTITUCION } from '../constants/pasantias'
import { useGuardarInstitucion } from '../hooks/useInstituciones'
import { institucionSchema, type InstitucionFormData } from '../schemas/institucion.schema'
import type { InstitucionEducativa } from '../services/institucionesService'

interface Props {
  opened: boolean
  /** La que se corrige; sin ella, una nueva. */
  institucion: InstitucionEducativa | null
  onClose: () => void
}

/** Una universidad, escuela politécnica, instituto o colegio del catálogo. */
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
      provincia_id: institucion?.provincia_id ?? null,
      canton_id: institucion?.canton_id ?? null,
      activa: institucion?.activa ?? true,
    },
  })
  const { obligatorio, contexto } = useCamposObligatorios(institucionSchema, control)

  const provinciaId = useWatch({ control, name: 'provincia_id' })
  const { data: provincias = [] } = useProvincias()
  const { data: cantones = [] } = useCantones(provinciaId ?? null)

  const enviar = (v: InstitucionFormData) =>
    guardar
      .mutateAsync({
        id: institucion?.id,
        data: { nombre: v.nombre, siglas: v.siglas || null, tipo: v.tipo, canton_id: v.canton_id ?? null, activa: v.activa },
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
              placeholder="Como figura en el convenio"
              withAsterisk={obligatorio('nombre')}
              error={errors.nombre?.message}
              {...contained}
              {...register('nombre')}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Siglas" placeholder="Opcional" error={errors.siglas?.message} {...contained} {...register('siglas')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="tipo"
              control={control}
              render={({ field }) => (
                <Select
                  label="Tipo"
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
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="provincia_id"
              control={control}
              render={({ field }) => (
                <Select
                  label="Provincia"
                  searchable
                  clearable
                  data={provincias.map((p) => ({ value: String(p.id), label: p.nombre }))}
                  {...contained}
                  value={field.value ? String(field.value) : null}
                  onChange={(v) => {
                    field.onChange(v ? Number(v) : null)
                    setValue('canton_id', null)
                  }}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="canton_id"
              control={control}
              render={({ field }) => (
                <Select
                  label="Cantón"
                  searchable
                  clearable
                  disabled={!provinciaId}
                  placeholder={provinciaId ? undefined : 'Elija primero la provincia'}
                  data={cantones.map((c) => ({ value: String(c.id), label: c.nombre }))}
                  error={errors.canton_id?.message}
                  {...contained}
                  value={field.value ? String(field.value) : null}
                  onChange={(v) => field.onChange(v ? Number(v) : null)}
                />
              )}
            />
          </Grid.Col>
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
