'use client'

import { Stack, Text, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { formatFecha, fromDateValue, toDateValue } from '@/lib/fecha'
import { useCambiarDescanso } from '../hooks/useFeriados'
import type { DiaNoLaborable } from '../services/feriadoService'
import { diaDeLaSemana, noSirveDeDescanso } from '../utils/feriados'
import { AvisoDeTramites } from './AvisoDeTramites'
import { cambiarDescansoSchema, type CambiarDescansoFormData } from './feriado.schema'

interface Props {
  /** El día que se cambia; `null` cierra el modal. */
  dia: DiaNoLaborable | null
  dias: DiaNoLaborable[]
  onClose: () => void
}

/**
 * Cuando el decreto se aparta de la regla (docs/diseno-feriados.md, 4.3): el
 * día nuevo y la norma. El nombre y la fecha del feriado no se tocan.
 */
export function CambiarDescansoModal({ dia, dias, onClose }: Props) {
  return dia ? <Formulario key={dia.clave} dia={dia} dias={dias} onClose={onClose} /> : null
}

function Formulario({ dia, dias, onClose }: { dia: DiaNoLaborable; dias: DiaNoLaborable[]; onClose: () => void }) {
  const contained = useContainedInput()
  const cambiar = useCambiarDescanso(dia)

  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<CambiarDescansoFormData>({
    resolver: zodResolver(cambiarDescansoSchema),
    defaultValues: { descanso: dia.descanso, norma: dia.norma ?? '' },
  })
  const { obligatorio } = useCamposObligatorios(cambiarDescansoSchema, control)
  const descanso = useWatch({ control, name: 'descanso' })

  const guardar = async (v: CambiarDescansoFormData) => {
    try {
      await cambiar.mutateAsync(v)
      onClose()
    } catch (error) {
      const campos = erroresDeCampo(error)
      for (const campo of ['descanso', 'norma'] as const) {
        if (campos?.[campo]) setError(campo, { type: 'server', message: campos[campo] })
      }
    }
  }

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Cambiar el descanso"
      onSubmit={handleSubmit(guardar)}
      submitLabel="Cambiar el descanso"
      submitting={cambiar.isPending}
      size="md"
    >
      <Stack gap="sm">
        <Text size="sm">
          <b>{dia.nombre}</b> es el {diaDeLaSemana(dia.fecha)} {formatFecha(dia.fecha)}, y se descansa{' '}
          {dia.trasladado ? `el ${diaDeLaSemana(dia.descanso)} ${formatFecha(dia.descanso)}` : 'ese mismo día'}.
        </Text>
        <Controller
          name="descanso"
          control={control}
          render={({ field }) => (
            <DatePickerInput
              label="Se descansa el"
              placeholder="Seleccionar día"
              valueFormat="dddd DD/MM/YYYY"
              excludeDate={noSirveDeDescanso(dias, dia)}
              withAsterisk={obligatorio('descanso')}
              error={errors.descanso?.message}
              {...contained}
              value={toDateValue(field.value)}
              onChange={(d) => field.onChange(fromDateValue(d))}
            />
          )}
        />
        <TextInput
          label="Norma"
          placeholder="El decreto o la resolución que lo dispone"
          withAsterisk={obligatorio('norma')}
          error={errors.norma?.message}
          {...contained}
          {...register('norma')}
        />
        {/* El mismo día, para agregarle la norma, no mueve ningún plazo. */}
        {descanso !== dia.descanso && <AvisoDeTramites fecha={descanso} anterior={dia.descanso} />}
      </Stack>
    </FormModal>
  )
}
