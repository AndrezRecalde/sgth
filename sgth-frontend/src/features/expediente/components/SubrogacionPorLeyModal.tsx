'use client'

import { Alert, Grid, Select, Stack, Textarea, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { IconInfoCircle } from '@tabler/icons-react'
import { Controller, useForm, type DefaultValues } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { fromDateValue, toDateValue } from '@/lib/fecha'
import { useRegistrarSubrogacionPorLey } from '../hooks/useAutoridadesElectas'
import { MOTIVO_LABELS } from '../utils/subrogaciones'
import {
  MOTIVOS_DE_LA_AUSENCIA_DEL_PREFECTO, subrogacionPorLeySchema, type SubrogacionPorLeyFormData,
} from '../schemas/subrogacionPorLey.schema'

/*
| Las de una autoridad electa, con las etiquetas del módulo. Era una lista
| propia que incluía «Comisión de servicios», figura de los servidores (LOSEP,
| Art. 30) que al Prefecto no se le concede (revisión del 2026-12-07).
*/
const MOTIVOS = MOTIVOS_DE_LA_AUSENCIA_DEL_PREFECTO.map((value) => ({ value, label: MOTIVO_LABELS[value] }))

/**
 * El motivo arranca sin elegir. Venía en «Vacaciones», que desde el 2026-12-02
 * preparan solas la subrogación: lo que llega aquí a mano suele ser otra cosa.
 */
const VALORES_INICIALES: DefaultValues<SubrogacionPorLeyFormData> = {
  fecha_inicio: '', fecha_fin: '', resolucion_numero: '', observacion: '',
}

interface Props {
  opened: boolean
  onClose: () => void
}

/**
 * La subrogación por ley del Viceprefecto (COOTAD Art. 52 núm. 1; fase 4.1b): si la
 * ausencia del Prefecto pasa de tres días, lo subroga y recibe su remuneración.
 * La de una licencia o unas vacaciones del Consejo se prepara sola; esta es para
 * las demás ausencias, o para cuando no se pudo preparar. Quién subroga a quién
 * lo decide el sistema.
 */
export function SubrogacionPorLeyModal({ opened, onClose }: Props) {
  // Se monta al abrir: el formulario arranca limpio sin resetear desde un efecto.
  return opened ? <FormularioSubrogacionPorLey onClose={onClose} /> : null
}

function FormularioSubrogacionPorLey({ onClose }: { onClose: () => void }) {
  const contained = useContainedInput()
  const registrar = useRegistrarSubrogacionPorLey()

  const {
    control,
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<SubrogacionPorLeyFormData>({
    resolver: zodResolver(subrogacionPorLeySchema),
    defaultValues: VALORES_INICIALES,
  })
  // El asterisco de cada campo, del esquema que lo valida (observación O1).
  const { obligatorio } = useCamposObligatorios(subrogacionPorLeySchema, control)

  const guardar = async (valores: SubrogacionPorLeyFormData) => {
    try {
      await registrar.mutateAsync({ ...valores, observacion: valores.observacion?.trim() || null })
      onClose()
    } catch (error) {
      const campos = erroresDeCampo(error)
      // También la observación, que el formulario enseña: un 422 solo en ella
      // no se pintaba en ningún sitio ni se notificaba.
      for (const campo of ['fecha_inicio', 'fecha_fin', 'motivo', 'resolucion_numero', 'observacion'] as const) {
        if (campos?.[campo]) setError(campo, { type: 'server', message: campos[campo] })
      }
    }
  }

  const fecha = (name: 'fecha_inicio' | 'fecha_fin', label: string) => (
    <Controller
      name={name}
      control={control}
      render={({ field }) => (
        <DatePickerInput
          label={label}
          withAsterisk={obligatorio(name)}
          valueFormat="DD/MM/YYYY"
          popoverProps={{ withinPortal: true, zIndex: 1100 }}
          error={errors[name]?.message}
          {...contained}
          value={toDateValue(field.value)}
          onChange={(v) => field.onChange(fromDateValue(v))}
        />
      )}
    />
  )

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Subrogación por ley del Viceprefecto"
      onSubmit={handleSubmit(guardar)}
      submitLabel="Preparar subrogación"
      submitting={registrar.isPending}
      size="md"
    >
      <Stack gap="md">
        <Alert color="ocean" variant="light" icon={<IconInfoCircle size={16} />}>
          Si la ausencia del Prefecto pasa de tres días, el Viceprefecto lo subroga
          y recibe su remuneración (COOTAD Art. 52 núm. 1). Se prepara en borrador; al
          registrarse, firma como autoridad nominadora «(S)» mientras dure, y se avisa
          a todos los servidores con un comunicado en el Portal.
        </Alert>

        <Grid gap="sm">
          <Grid.Col span={{ base: 12, sm: 6 }}>{fecha('fecha_inicio', 'Desde')}</Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>{fecha('fecha_fin', 'Hasta')}</Grid.Col>
        </Grid>

        <Controller
          name="motivo"
          control={control}
          render={({ field }) => (
            <Select
              label="Motivo de la ausencia"
              withAsterisk={obligatorio('motivo')}
              allowDeselect={!obligatorio('motivo')}
              placeholder="Seleccione el motivo"
              data={MOTIVOS}
              value={field.value ?? null}
              onChange={(v) => field.onChange(v ?? undefined)}
              error={errors.motivo?.message}
              {...contained}
            />
          )}
        />

        <TextInput
          label="Oficio o resolución N.º"
          withAsterisk={obligatorio('resolucion_numero')}
          description="El oficio que comunica la ausencia o la resolución del Consejo."
          error={errors.resolucion_numero?.message}
          {...contained}
          {...register('resolucion_numero')}
        />

        <Textarea
          label="Observación"
          withAsterisk={obligatorio('observacion')}
          placeholder="Opcional"
          autosize
          minRows={2}
          error={errors.observacion?.message}
          {...contained}
          {...register('observacion')}
        />
      </Stack>
    </FormModal>
  )
}
