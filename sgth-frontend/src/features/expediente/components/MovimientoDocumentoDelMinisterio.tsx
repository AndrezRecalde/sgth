'use client'

import { Button, Grid, Group, Select, Textarea, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useWatch, type UseFormReturn } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { fromDateValueOrNull, toDateValue } from '@/lib/fecha'
import type { MovimientoFormData } from '../schemas/movimiento.schema'

const ACTOS = [
  { value: 'decreto', label: 'Decreto' },
  { value: 'acuerdo', label: 'Acuerdo' },
  { value: 'resolucion', label: 'Resolución' },
]

/**
 * Lo que el documento con el formato del Ministerio pide además (fase 6.1):
 * la base legal que imprime la explicación y el decreto, acuerdo o resolución
 * que origina la acción.
 *
 * La base legal arranca vacía y se ve la de la clase como sugerencia: vacía,
 * el documento imprime la de la clase, y al suscribir queda congelada. Para
 * corregirla se copia y se edita; así no hace falta reescribirla al cambiar de
 * clase o de causal.
 */
export function MovimientoDocumentoDelMinisterio({
  form,
  baseDeLaClase,
}: {
  form: UseFormReturn<MovimientoFormData>
  /** La que pone la clase, o su causal si la tiene. */
  baseDeLaClase?: string | null
}) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<MovimientoFormData>()
  const { control, register, setValue, formState: { errors } } = form
  const base = useWatch({ control, name: 'base_legal' })

  /** El marcador de un campo que puede faltar; obligatorio, ninguno. */
  const opcional = (campo: keyof MovimientoFormData, texto: string) =>
    obligatorio(campo) ? undefined : texto

  return (
    <>
      <Textarea
        label="Base legal"
        withAsterisk={obligatorio('base_legal')}
        // Sin la de la clase, un ejemplo de formato: repetir la etiqueta no
        // decía nada (regla 07).
        placeholder={baseDeLaClase ?? 'Ej: LOSEP Art. 58; Reglamento General, Art. 143'}
        description="Vacía, el documento imprime la de la clase. Se congela al suscribir."
        autosize
        minRows={2}
        error={errors.base_legal?.message}
        {...contained}
        {...register('base_legal')}
      />
      {baseDeLaClase && !base?.trim() && (
        <Group justify="flex-end" mt={-6}>
          <Button size="compact-xs" variant="subtle" onClick={() => setValue('base_legal', baseDeLaClase, { shouldDirty: true })}>
            Copiar la de la clase para corregirla
          </Button>
        </Group>
      )}

      {/* Una rejilla y no un `Group grow`: con `grow` los tres no bajaban de
          línea, y en un teléfono quedaban de unos 100 px con la etiqueta
          cortada (regla 07, rejilla). Y el marcador ya no dice «Opcional»
          cuando el asterisco dice lo contrario: elegido el acto, el número
          y la fecha se vuelven obligatorios, y al revés. */}
      <Grid>
        <Grid.Col span={{ base: 12, sm: 4 }}>
          <Controller
            name="acto_origen_tipo"
            control={control}
            render={({ field }) => (
              <Select
                label="Acto que la origina"
                withAsterisk={obligatorio('acto_origen_tipo')}
                placeholder={opcional('acto_origen_tipo', 'Ninguno')}
                data={ACTOS}
                clearable
                error={errors.acto_origen_tipo?.message}
                {...contained}
                value={field.value ?? null}
                onChange={(v) => field.onChange(v)}
              />
            )}
          />
        </Grid.Col>
        <Grid.Col span={{ base: 12, sm: 4 }}>
          <TextInput
            label="Número del acto"
            withAsterisk={obligatorio('acto_origen_numero')}
            placeholder={opcional('acto_origen_numero', 'Opcional')}
            error={errors.acto_origen_numero?.message}
            {...contained}
            {...register('acto_origen_numero')}
          />
        </Grid.Col>
        <Grid.Col span={{ base: 12, sm: 4 }}>
          <Controller
            name="acto_origen_fecha"
            control={control}
            render={({ field }) => (
              <DatePickerInput
                label="Fecha del acto"
                withAsterisk={obligatorio('acto_origen_fecha')}
                placeholder={opcional('acto_origen_fecha', 'Opcional')}
                valueFormat="DD/MM/YYYY"
                clearable
                maxDate={new Date()}
                value={toDateValue(field.value)}
                onChange={(d) => field.onChange(fromDateValueOrNull(d))}
                error={errors.acto_origen_fecha?.message}
                {...contained}
              />
            )}
          />
        </Grid.Col>
      </Grid>
    </>
  )
}
