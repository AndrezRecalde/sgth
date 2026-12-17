'use client'

import { Grid, Switch, TextInput, Textarea } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useWatch, type UseFormReturn } from 'react-hook-form'
import { SectionCard } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { fromDateValueOrNull, hoyIso, toDateValue } from '@/lib/fecha'
import { BuscarServidorSelect } from '@/features/expediente/components/BuscarServidorSelect'
import type { BienFormData } from '../schemas/bien.schema'
import { ubicacionesService } from '../services/ubicacionesService'
import { AYUDA_QUIEN_LO_USA } from '../utils/custodia'

interface Props {
  form: UseFormReturn<BienFormData>
}

/**
 * Al registrar: entregarlo ya en custodia (2026-12-17). Antes eran dos pasos,
 * el alta y, desde la ficha, «Entregar en custodia». Pide lo mismo que la
 * entrega, y si la entrega no procede el equipo tampoco queda registrado.
 */
export function BienFormCustodia({ form }: Props) {
  const contained = useContainedInput()
  const { control, register, getValues, setValue, formState: { errors } } = form
  const [entregar, prestable] = useWatch({ control, name: ['entregar_ahora', 'prestable'] })

  // Como en la entrega: sin ubicación puesta, se propone la habitual de la
  // unidad del custodio. Una ubicación ya puesta no se toca.
  const proponerUbicacion = (servidorId: number | null) => {
    if (!servidorId || getValues('ubicacion_id')) return
    ubicacionesService.sugerida({ servidor_id: servidorId })
      .then((u) => { if (u && !getValues('ubicacion_id')) setValue('ubicacion_id', u.id, { shouldDirty: true }) })
      .catch(() => undefined)
  }

  return (
    <SectionCard title="Custodia">
      <Grid>
        <Grid.Col span={12}>
          <Controller name="entregar_ahora" control={control} render={({ field }) => (
            <Switch
              label="Entregarlo ahora en custodia"
              description={prestable
                ? 'Es un equipo de préstamo: se presta, no se entrega en custodia.'
                : 'Registra también la entrega, con su acta. Si no, se entrega después desde la ficha.'}
              disabled={prestable}
              checked={field.value && !prestable}
              onChange={(e) => field.onChange(e.currentTarget.checked)}
            />
          )} />
        </Grid.Col>

        {entregar && !prestable && (
          <>
            <Grid.Col span={{ base: 12, sm: 8 }}>
              <Controller name="custodia.servidor_id" control={control} render={({ field }) => (
                <BuscarServidorSelect label="Custodio" required value={field.value}
                  onChange={(id) => { field.onChange(id); proponerUbicacion(id) }}
                  error={errors.custodia?.servidor_id?.message} />
              )} />
            </Grid.Col>
            <Grid.Col span={{ base: 12, sm: 4 }}>
              <Controller name="custodia.fecha_asignacion" control={control} render={({ field }) => (
                <DatePickerInput label="Fecha de la entrega" valueFormat="DD/MM/YYYY" withAsterisk maxDate={hoyIso()}
                  error={errors.custodia?.fecha_asignacion?.message} {...contained}
                  value={toDateValue(field.value)} onChange={(d) => field.onChange(fromDateValueOrNull(d) ?? '')} />
              )} />
            </Grid.Col>
            <Grid.Col span={12}>
              <Controller name="custodia.usuario_servidor_id" control={control} render={({ field }) => (
                <BuscarServidorSelect label="Quién lo usa, si no es el custodio" value={field.value}
                  description={AYUDA_QUIEN_LO_USA}
                  onChange={field.onChange} error={errors.custodia?.usuario_servidor_id?.message} />
              )} />
            </Grid.Col>
            <Grid.Col span={12}>
              <TextInput label="Número de memorando" placeholder="Ej.: Memorando Nº 066 GADPE-HAP-GTIC-2026"
                error={errors.custodia?.memorando_numero?.message} {...contained} {...register('custodia.memorando_numero')} />
            </Grid.Col>
            <Grid.Col span={12}>
              <Textarea label="Observaciones de la entrega" placeholder="Opcional. Ej.: Se entrega con cargador y maletín."
                autosize minRows={2} error={errors.custodia?.observaciones?.message} {...contained} {...register('custodia.observaciones')} />
            </Grid.Col>
          </>
        )}
      </Grid>
    </SectionCard>
  )
}
