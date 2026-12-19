'use client'

import { Select, Stack, Switch, Textarea } from '@mantine/core'
import { Controller, type Control, type FieldErrors, type UseFormRegister } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import { MOTIVOS_BAJA } from '@/features/inventario-ti/constants/bajas'
import type { ResolverFormData } from '../schemas/tramite.schema'

interface Props {
  control: Control<ResolverFormData>
  register: UseFormRegister<ResolverFormData>
  errors: FieldErrors<ResolverFormData>
  abierta: boolean
}

/**
 * El equipo que no tiene arreglo (2026-12-16): su baja se propone al resolver,
 * ligada al ticket, con lo que pide la ficha: motivo, diagnóstico técnico y
 * recomendación. Espera al jefe de TIC. Salió de ResolverTicketModal cuando
 * llegó el tipo de soporte (2026-12-19).
 */
export function ProponerBajaAlResolver({ control, register, errors, abierta }: Props) {
  const contained = useContainedInput()

  return (
    <Stack gap="xs">
      <Controller name="proponer_baja" control={control} render={({ field }) => (
        <Switch label="Proponer la baja de este equipo"
          description="Si no tiene arreglo. Sigue en servicio hasta que el jefe de TIC apruebe la baja."
          checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
      )} />
      {abierta && (
        <>
          <Controller name="baja_motivo" control={control} render={({ field }) => (
            <Select label="Motivo de la baja" data={MOTIVOS_BAJA} allowDeselect={false} withAsterisk
              error={errors.baja_motivo?.message} {...contained}
              value={field.value} onChange={(v) => v && field.onChange(v)} />
          )} />
          <Textarea label="Diagnóstico técnico" withAsterisk autosize minRows={3}
            description="Va en el informe técnico de baja, que se firma: la causa y lo que se probó."
            placeholder="Ej.: El motor de arrastre está quemado y el repuesto ya no se fabrica. Se probó con otro cable y otra toma."
            error={errors.baja_diagnostico?.message} {...contained} {...register('baja_diagnostico')} />
          <Textarea label="Recomendación" autosize minRows={2} placeholder="Ej.: Dar de baja y reponer el equipo."
            error={errors.baja_recomendacion?.message} {...contained} {...register('baja_recomendacion')} />
        </>
      )}
    </Stack>
  )
}
