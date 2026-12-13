'use client'

import { Autocomplete, Grid, Select, Switch } from '@mantine/core'
import { Controller, useWatch, type Control, type FieldErrors, type UseFormSetValue } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { useCantones } from '@/features/expediente/hooks/useCantones'
import { useProvincias } from '@/features/expediente/hooks/useProvincias'
import { PAISES_EXTRANJEROS } from '../constants/pasantias'
import type { InstitucionFormData } from '../schemas/institucion.schema'

interface Props {
  control: Control<InstitucionFormData>
  setValue: UseFormSetValue<InstitucionFormData>
  errors: FieldErrors<InstitucionFormData>
}

/**
 * Dónde está la institución: la provincia y el cantón si es de Ecuador, o su
 * país si es extranjera, como la UNIR.
 */
export function UbicacionInstitucion({ control, setValue, errors }: Props) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<InstitucionFormData>()

  const extranjera = useWatch({ control, name: 'extranjera' })
  const provinciaId = useWatch({ control, name: 'provincia_id' })
  const { data: provincias = [] } = useProvincias()
  const { data: cantones = [] } = useCantones(extranjera ? null : (provinciaId ?? null))

  return (
    <>
      <Grid.Col span={12}>
        <Controller
          name="extranjera"
          control={control}
          render={({ field }) => (
            <Switch
              label="Institución extranjera"
              description="Por ejemplo, la UNIR: lleva su país en lugar de la provincia y el cantón."
              checked={field.value}
              onChange={(e) => field.onChange(e.currentTarget.checked)}
            />
          )}
        />
      </Grid.Col>
      {extranjera ? (
        // Sola en su fila: a media anchura dejaba la otra mitad vacía.
        <Grid.Col span={12}>
          <Controller
            name="pais"
            control={control}
            render={({ field }) => (
              <Autocomplete
                label="País"
                placeholder="Elija o escriba el país"
                // Sugerencias y no lista cerrada: puede llegar de cualquier país.
                data={PAISES_EXTRANJEROS}
                withAsterisk={obligatorio('pais')}
                error={errors.pais?.message}
                {...contained}
                value={field.value ?? ''}
                onChange={field.onChange}
              />
            )}
          />
        </Grid.Col>
      ) : (
        <>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="provincia_id"
              control={control}
              render={({ field }) => (
                <Select
                  label="Provincia"
                  placeholder="Elija la provincia"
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
                  placeholder={provinciaId ? 'Elija el cantón' : 'Elija primero la provincia'}
                  data={cantones.map((c) => ({ value: String(c.id), label: c.nombre }))}
                  error={errors.canton_id?.message}
                  {...contained}
                  value={field.value ? String(field.value) : null}
                  onChange={(v) => field.onChange(v ? Number(v) : null)}
                />
              )}
            />
          </Grid.Col>
        </>
      )}
    </>
  )
}
