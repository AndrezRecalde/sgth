'use client'

import { Grid, NumberInput, Select, Switch, Text, TextInput } from '@mantine/core'
import { Controller, useFormContext, useWatch } from 'react-hook-form'
import { SectionHeading } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { numeroDe } from '@/lib/numero'
import { OPCIONES_ETNIA, OPCIONES_TIPO_DISCAPACIDAD } from '../constants/pasantias'
import { esMenorEn, type EstudianteData } from '../schemas/pasantia.schema'

type ConEstudiante = { pasante: EstudianteData }

interface Props {
  /** El día desde el que se mide si es menor de edad: el inicio de la práctica, o hoy. */
  fechaReferencia: string
}

/**
 * Lo que pide el reporte de equidad (LOSEP, art. 59) y, si es menor de edad,
 * su representante (docs/diseno-pasantias.md, 3.3). Nada de salud (DU4).
 */
export function CamposEquidad({ fechaReferencia }: Props) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<ConEstudiante>()
  const { register, control, formState: { errors } } = useFormContext<ConEstudiante>()
  const e = errors.pasante
  const [discapacidad, nacimiento, representante] = useWatch({
    control,
    name: ['pasante.tiene_discapacidad', 'pasante.fecha_nacimiento', 'pasante.representante_nombre'],
  })
  const conRepresentante = esMenorEn(nacimiento, fechaReferencia) || Boolean(representante)

  return (
    <Grid>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="pasante.autoidentificacion_etnica"
          control={control}
          render={({ field }) => (
            <Select
              label="Autoidentificación étnica"
              placeholder="Opcional"
              data={OPCIONES_ETNIA}
              clearable
              {...contained}
              value={field.value ?? null}
              onChange={(v) => field.onChange(OPCIONES_ETNIA.find((o) => o.value === v)?.value ?? null)}
            />
          )}
        />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }} style={{ display: 'flex', alignItems: 'flex-end' }}>
        <Switch label="Tiene discapacidad" {...register('pasante.tiene_discapacidad')} />
      </Grid.Col>
      {discapacidad && (
        <>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="pasante.tipo_discapacidad"
              control={control}
              render={({ field }) => (
                <Select
                  label="Tipo de discapacidad"
                  data={OPCIONES_TIPO_DISCAPACIDAD}
                  withAsterisk={obligatorio('pasante.tipo_discapacidad')}
                  error={e?.tipo_discapacidad?.message}
                  {...contained}
                  value={field.value ?? null}
                  onChange={(v) => field.onChange(OPCIONES_TIPO_DISCAPACIDAD.find((o) => o.value === v)?.value ?? null)}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="pasante.porcentaje_discapacidad"
              control={control}
              render={({ field }) => (
                <NumberInput
                  label="Porcentaje del carné"
                  suffix=" %"
                  min={1}
                  max={100}
                  allowDecimal={false}
                  hideControls
                  withAsterisk={obligatorio('pasante.porcentaje_discapacidad')}
                  error={e?.porcentaje_discapacidad?.message}
                  {...contained}
                  value={field.value ?? ''}
                  onChange={(v) => field.onChange(numeroDe(v) ?? null)}
                />
              )}
            />
          </Grid.Col>
        </>
      )}

      {conRepresentante && (
        <>
          <Grid.Col span={12}>
            <SectionHeading title="Representante" mb={4} />
            <Text size="xs" c="dimmed">Es menor de edad al empezar la práctica.</Text>
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Nombre del representante" withAsterisk={obligatorio('pasante.representante_nombre')} error={e?.representante_nombre?.message} {...contained} {...register('pasante.representante_nombre')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Su cédula" withAsterisk={obligatorio('pasante.representante_documento')} error={e?.representante_documento?.message} {...contained} {...register('pasante.representante_documento')} />
          </Grid.Col>
          <Grid.Col span={{ base: 6 }}>
            <TextInput label="Parentesco" withAsterisk={obligatorio('pasante.representante_parentesco')} error={e?.representante_parentesco?.message} {...contained} {...register('pasante.representante_parentesco')} />
          </Grid.Col>
          <Grid.Col span={{ base: 6 }}>
            <TextInput label="Teléfono" withAsterisk={obligatorio('pasante.representante_telefono')} error={e?.representante_telefono?.message} {...contained} {...register('pasante.representante_telefono')} />
          </Grid.Col>
        </>
      )}
    </Grid>
  )
}
