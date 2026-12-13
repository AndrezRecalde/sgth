'use client'

import { Grid, NumberInput, TextInput } from '@mantine/core'
import { Controller, useFormContext } from 'react-hook-form'
import { SectionHeading } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { numeroDe } from '@/lib/numero'
import type { PracticaData } from '../schemas/pasantia.schema'
import { CampoFecha } from './CampoFecha'

/**
 * Lo propio de la pasantía del Ministerio del Trabajo: el reconocimiento, la
 * certificación presupuestaria y el IESS (Acuerdo MDT-2017-0109, arts. 11 a
 * 13). El SGTH lo registra; no lo calcula ni lo paga (diseño, 5.2). El mínimo
 * —un tercio del salario básico del año— lo comprueba el backend.
 */
export function CamposMinisterio({ conSalidaIess }: { conSalidaIess: boolean }) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<PracticaData>()
  const { register, control, formState: { errors } } = useFormContext<PracticaData>()

  return (
    <>
      <Grid.Col span={12}><SectionHeading title="Pasantía del Ministerio del Trabajo" mb={0} /></Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="reconocimiento_mensual"
          control={control}
          render={({ field }) => (
            <NumberInput
              label="Reconocimiento mensual"
              description="Al menos un tercio del salario básico."
              placeholder="Ej: 160.00"
              min={0}
              decimalScale={2}
              decimalSeparator="."
              hideControls
              prefix="$ "
              withAsterisk={obligatorio('reconocimiento_mensual')}
              error={errors.reconocimiento_mensual?.message}
              {...contained}
              value={field.value ?? ''}
              onChange={(v) => field.onChange(numeroDe(v) ?? null)}
            />
          )}
        />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput
          label="Certificación presupuestaria N.º"
          description="Se puede anotar después."
          placeholder="Ej: CP-2026-0456"
          error={errors.certificacion_presupuestaria?.message}
          {...contained}
          {...register('certificacion_presupuestaria')}
        />
      </Grid.Col>
      {/* Sola en su fila al registrar: a media anchura dejaba la otra mitad vacía. */}
      <Grid.Col span={{ base: 12, sm: conSalidaIess ? 6 : 12 }}>
        <CampoFecha control={control} name="iess_entrada" label="Aviso de entrada al IESS" placeholder="Sin aviso todavía" error={errors.iess_entrada?.message} />
      </Grid.Col>
      {conSalidaIess && (
        <Grid.Col span={{ base: 12, sm: 6 }}>
          <CampoFecha control={control} name="iess_salida" label="Aviso de salida del IESS" placeholder="Sin aviso todavía" error={errors.iess_salida?.message} />
        </Grid.Col>
      )}
    </>
  )
}
