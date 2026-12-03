'use client'

import { Grid, Select, TextInput } from '@mantine/core'
import { Controller, useFormContext } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { OPCIONES_GENERO } from '../constants/pasantias'
import type { EstudianteData } from '../schemas/pasantia.schema'
import { CampoFecha } from './CampoFecha'

type ConEstudiante = { pasante: EstudianteData }

/**
 * Quién es y cómo se le ubica. El documento va aparte: en el registro se busca
 * primero, y al corregir no cambia (docs/diseno-pasantias.md, 6.4).
 */
export function CamposEstudiante() {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<ConEstudiante>()
  const { register, control, formState: { errors } } = useFormContext<ConEstudiante>()
  const e = errors.pasante

  return (
    <Grid>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput label="Nombres" withAsterisk={obligatorio('pasante.nombres')} error={e?.nombres?.message} {...contained} {...register('pasante.nombres')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput label="Apellidos" withAsterisk={obligatorio('pasante.apellidos')} error={e?.apellidos?.message} {...contained} {...register('pasante.apellidos')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="pasante.genero"
          control={control}
          render={({ field }) => (
            <Select
              label="Género"
              data={OPCIONES_GENERO}
              allowDeselect={false}
              withAsterisk={obligatorio('pasante.genero')}
              error={e?.genero?.message}
              {...contained}
              value={field.value ?? null}
              onChange={(v) => field.onChange(OPCIONES_GENERO.find((o) => o.value === v)?.value)}
            />
          )}
        />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <CampoFecha control={control} name="pasante.fecha_nacimiento" label="Fecha de nacimiento" error={e?.fecha_nacimiento?.message} pasada />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput label="Correo" type="email" placeholder="Opcional" error={e?.correo?.message} {...contained} {...register('pasante.correo')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput label="Teléfono" placeholder="Opcional" error={e?.telefono?.message} {...contained} {...register('pasante.telefono')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 5 }}>
        <TextInput label="Contacto de emergencia" placeholder="Nombre" error={e?.contacto_emergencia_nombre?.message} {...contained} {...register('pasante.contacto_emergencia_nombre')} />
      </Grid.Col>
      <Grid.Col span={{ base: 6, sm: 3 }}>
        <TextInput label="Parentesco" placeholder="Opcional" error={e?.contacto_emergencia_parentesco?.message} {...contained} {...register('pasante.contacto_emergencia_parentesco')} />
      </Grid.Col>
      <Grid.Col span={{ base: 6, sm: 4 }}>
        <TextInput label="Teléfono del contacto" placeholder="Opcional" error={e?.contacto_emergencia_telefono?.message} {...contained} {...register('pasante.contacto_emergencia_telefono')} />
      </Grid.Col>
    </Grid>
  )
}
