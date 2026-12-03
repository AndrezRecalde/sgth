'use client'

import { DatePickerInput } from '@mantine/dates'
import { Controller, type Control, type FieldPath, type FieldValues } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { fromDateValueOrNull, toDateValue } from '@/lib/fecha'

interface Props<T extends FieldValues> {
  control: Control<T>
  name: FieldPath<T>
  label: string
  error?: string
  /**
   * Lo que se lee con el campo vacío. Va aquí y no en una descripción, que
   * empuja el campo hacia abajo y lo desalinea de sus vecinos.
   */
  placeholder?: string
  /** Lo ya ocurrido no puede tener fecha futura. */
  pasada?: boolean
}

/**
 * Una fecha del formulario, guardada como `YYYY-MM-DD`. El asterisco sale del
 * esquema, que el formulario pasa por `CamposObligatorios`.
 */
export function CampoFecha<T extends FieldValues>({
  control, name, label, error, placeholder = 'Seleccionar fecha', pasada = false,
}: Props<T>) {
  const contained = useContainedInput()
  const obligatoria = useObligatorio<T>()(name)

  return (
    <Controller
      name={name}
      control={control}
      render={({ field }) => (
        <DatePickerInput
          label={label}
          placeholder={placeholder}
          valueFormat="DD/MM/YYYY"
          withAsterisk={obligatoria}
          clearable={!obligatoria}
          maxDate={pasada ? new Date() : undefined}
          popoverProps={{ withinPortal: true, zIndex: 1100 }}
          error={error}
          {...contained}
          value={toDateValue(typeof field.value === 'string' ? field.value : null)}
          onChange={(d) => field.onChange(fromDateValueOrNull(d))}
        />
      )}
    />
  )
}
