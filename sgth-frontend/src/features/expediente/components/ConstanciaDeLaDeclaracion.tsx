'use client'

import { FileInput, Grid, Select, TextInput } from '@mantine/core'
import { Controller, type Control, type FieldErrors } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { declaracionSchema, type DeclaracionFormData } from '../schemas/declaracion.schema'

interface Props {
  control: Control<DeclaracionFormData>
  errors: FieldErrors<DeclaracionFormData>
  /** El nombre del PDF que ya tiene, al editar. */
  archivoActual: string | null
}

/** Lo que se copia de la constancia de la Contraloría, y la constancia misma. */
export function ConstanciaDeLaDeclaracion({ control, errors, archivoActual }: Props) {
  const contained = useContainedInput()
  const { obligatorio } = useCamposObligatorios(declaracionSchema, control)

  return (
    <>
      <Grid>
        <Grid.Col span={{ base: 12, sm: 6 }}>
          <TextInput
            label="Código de barras"
            placeholder="Ej: 12345678"
            withAsterisk={obligatorio('codigo_barras')}
            {...contained}
            {...control.register('codigo_barras')}
            error={errors.codigo_barras?.message}
          />
        </Grid.Col>
        <Grid.Col span={{ base: 12, sm: 6 }}>
          <Controller
            name="persona_expuesta"
            control={control}
            render={({ field }) => (
              <Select
                label="Persona Expuesta Políticamente"
                placeholder="Sin verificar"
                data={[{ value: 'si', label: 'Sí' }, { value: 'no', label: 'No' }]}
                clearable
                {...contained}
                value={field.value}
                onChange={field.onChange}
                error={errors.persona_expuesta?.message}
              />
            )}
          />
        </Grid.Col>
      </Grid>

      <Controller
        name="documento"
        control={control}
        render={({ field }) => (
          <FileInput
            label={archivoActual ? 'Reemplazar la constancia (PDF)' : 'Constancia (PDF, opcional)'}
            placeholder={archivoActual ?? 'Hasta 10 MB'}
            accept="application/pdf"
            clearable
            {...contained}
            value={field.value ?? null}
            onChange={field.onChange}
            error={errors.documento?.message}
          />
        )}
      />
    </>
  )
}
