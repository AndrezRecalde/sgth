'use client'

import { Grid, Input, NumberInput, SegmentedControl, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useWatch, type UseFormReturn } from 'react-hook-form'
import { SectionHeading } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { fromDateValueOrNull, toDateValue } from '@/lib/fecha'
import type { MovimientoFormData } from '../schemas/movimiento.schema'
import { numeroDe } from '@/lib/numero'

const ORDENES = [
  { value: 'providencia', label: 'Providencia (medida cautelar)' },
  { value: 'sentencia', label: 'Sentencia ejecutoriada' },
]

/**
 * La sentencia que ordena la restitución [TH N15; fase 2.6]: la causa, quién
 * la dictó, cuándo y cuándo quedó ejecutoriada, y lo que el servidor dejó de
 * percibir. El puesto no se pide: vuelve al que tenía.
 *
 * Al obrero lo reintegra el juez que declara ineficaz su despido (Código del
 * Trabajo, Arts. 195.2 y 195.3; fase 4.5b), y basta la providencia que lo
 * ordena como medida cautelar. Las remuneraciones pendientes no se piden: si
 * la sentencia no las fija, el sistema las calcula como referencia.
 */
export function MovimientoDatosJudiciales({
  form,
  obrero = false,
}: {
  form: UseFormReturn<MovimientoFormData>
  /** El reintegro del obrero por despido ineficaz. */
  obrero?: boolean
}) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<MovimientoFormData>()
  const { control, register, setValue, formState: { errors } } = form

  const orden = useWatch({ control, name: 'orden_judicial' }) ?? 'providencia'
  const conSentencia = !obrero || orden === 'sentencia'

  /*
  | La regla que el servidor impone y la pantalla callaba: la orden judicial es
  | posterior a la cesación que deja sin efecto, y no se fecha en el futuro
  | —una sentencia que no se ha dictado no tiene fecha—. Dicho antes de
  | enviar, el rechazo deja de ser una sorpresa (N13).
  |
  | La fecha exacta de esa cesación no llega hasta este componente; el aviso
  | dice la regla, y el servidor da el día si la fecha no la cumple.
  */
  const reglaDeLaFecha = (name: 'fecha_sentencia' | 'fecha_ejecutoria' | 'fecha_providencia') =>
    name === 'fecha_ejecutoria'
      ? 'No anterior a la sentencia, y ya ejecutoriada.'
      : 'Posterior a la cesación que deja sin efecto.'

  const fecha = (name: 'fecha_sentencia' | 'fecha_ejecutoria' | 'fecha_providencia', label: string) => (
    <Controller
      name={name}
      control={control}
      render={({ field }) => (
        <DatePickerInput
          label={label}
          description={reglaDeLaFecha(name)}
          placeholder="Seleccionar fecha"
          valueFormat="DD/MM/YYYY"
          withAsterisk={obligatorio(name)}
          maxDate={new Date()}
          popoverProps={{ withinPortal: true, zIndex: 1100 }}
          value={toDateValue(field.value)}
          onChange={(d) => field.onChange(fromDateValueOrNull(d))}
          error={errors[name]?.message}
          {...contained}
        />
      )}
    />
  )

  // Una orden u otra, no las dos: lo del camino que se deja se borra.
  const elegirOrden = (valor: string) => {
    setValue('orden_judicial', valor === 'sentencia' ? 'sentencia' : 'providencia')
    if (valor === 'sentencia') {
      setValue('fecha_providencia', null)
    } else {
      setValue('fecha_sentencia', null)
      setValue('fecha_ejecutoria', null)
    }
  }

  return (
    <div>
      <SectionHeading title={obrero ? 'Orden judicial' : 'Sentencia'} mb="xs" />
      <Grid gap="sm">
        {obrero && (
          <Grid.Col span={12}>
            {/* Sin el patrón contained: un SegmentedControl no tiene casilla
                donde ponerle la etiqueta. */}
            <Input.Wrapper
              label="Qué ordena el reintegro"
              description="El juez lo ordena en la providencia que califica la demanda, sin esperar la sentencia (Código del Trabajo, Art. 195.2)."
            >
              {/* Con `Controller`, como todo control que no es un input nativo
                  (regla 07). El cambio pasa por `elegirOrden`, que borra las
                  fechas del camino que se deja. */}
              <Controller
                name="orden_judicial"
                control={control}
                render={({ field }) => (
                  <SegmentedControl data={ORDENES} value={field.value ?? 'providencia'} onChange={elegirOrden} fullWidth mt={4} />
                )}
              />
            </Input.Wrapper>
          </Grid.Col>
        )}
        <Grid.Col span={{ base: 12, sm: 6 }}>
          <TextInput
            label="Número de la causa"
            withAsterisk={obligatorio('causa_judicial_numero')}
            placeholder={obrero ? 'Ej. 08371-2026-00456' : 'Ej. 08281-2025-00123'}
            error={errors.causa_judicial_numero?.message}
            {...contained}
            {...register('causa_judicial_numero')}
          />
        </Grid.Col>
        <Grid.Col span={{ base: 12, sm: 6 }}>
          <TextInput
            label={obrero ? 'Unidad judicial' : 'Unidad judicial o tribunal'}
            withAsterisk={obligatorio('unidad_judicial')}
            placeholder={obrero
              ? 'Ej. Unidad Judicial de Trabajo de Esmeraldas'
              : 'Ej. Tribunal Distrital de lo Contencioso Administrativo'}
            error={errors.unidad_judicial?.message}
            {...contained}
            {...register('unidad_judicial')}
          />
        </Grid.Col>
        {conSentencia ? (
          <>
            <Grid.Col span={{ base: 12, sm: 6 }}>
              {fecha('fecha_sentencia', 'Fecha de la sentencia')}
            </Grid.Col>
            <Grid.Col span={{ base: 12, sm: 6 }}>
              {fecha('fecha_ejecutoria', 'Fecha de ejecutoría')}
            </Grid.Col>
          </>
        ) : (
          <Grid.Col span={{ base: 12, sm: 6 }}>
            {fecha('fecha_providencia', 'Fecha de la providencia')}
          </Grid.Col>
        )}
        {conSentencia && (
          <Grid.Col span={12}>
            <Controller
              name="remuneraciones_dejadas_de_percibir"
              control={control}
              render={({ field }) => (
                <NumberInput
                  label="Remuneraciones dejadas de percibir"
                  withAsterisk={obligatorio('remuneraciones_dejadas_de_percibir')}
                  description={obrero
                    ? 'Las que fija la sentencia, sin el recargo. Si no las fija, déjelo vacío: se calculan con la remuneración y los días fuera, más el 10 % (Art. 195.3).'
                    : 'Lo que la sentencia ordena pagar; 0 si no ordena nada. La nómina lo aplicará cuando llegue esa fase.'}
                  placeholder="0.00"
                  min={0}
                  decimalScale={2}
                  hideControls
                  error={errors.remuneraciones_dejadas_de_percibir?.message}
                  value={field.value ?? ''}
                  onChange={(v) => field.onChange(numeroDe(v) ?? null)}
                  {...contained}
                />
              )}
            />
          </Grid.Col>
        )}
      </Grid>
    </div>
  )
}
