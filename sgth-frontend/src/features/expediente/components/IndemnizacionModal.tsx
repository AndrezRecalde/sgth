'use client'

import { Alert, Grid, NumberInput, Select, Stack, TextInput } from '@mantine/core'
import { IconAlertTriangle } from '@tabler/icons-react'
import { Controller, useForm, type DefaultValues } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { numeroDe } from '@/lib/numero'
import { usePagosDeLaSalida } from '../hooks/useDesvinculaciones'
import { indemnizacionSchema, type IndemnizacionFormData } from '../schemas/desvinculacion.schema'
import type { ConceptoIndemnizacion } from '../services/desvinculacionService'

interface Props {
  opened: boolean
  onClose: () => void
  desvinculacionId: number
  /** Los conceptos que ofrece el backend, con su nombre. */
  conceptos: Record<ConceptoIndemnizacion, string>
}

/**
 * La indemnización que pagó Financiero (fase 7.4b). Iba en línea dentro del
 * paso, con campos de 30 px, sin asterisco y con el botón gris hasta escribir
 * tres caracteres en la resolución, sin decir por qué (revisión de diseño,
 * 2026-12-02).
 */
export function IndemnizacionModal({ opened, ...props }: Props) {
  return opened ? <Formulario {...props} /> : null
}

// Concepto y monto se omiten: los elige quien registra.
const VALORES_INICIALES: DefaultValues<IndemnizacionFormData> = { resolucion: '' }

function Formulario({ onClose, desvinculacionId, conceptos }: Omit<Props, 'opened'>) {
  const contained = useContainedInput()
  const { indemnizacion: registrar } = usePagosDeLaSalida(desvinculacionId)

  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<IndemnizacionFormData>({
    resolver: zodResolver(indemnizacionSchema),
    defaultValues: VALORES_INICIALES,
  })
  const { obligatorio } = useCamposObligatorios(indemnizacionSchema, control)

  const enviar = (v: IndemnizacionFormData) =>
    registrar.mutateAsync(v).then(onClose).catch((error) =>
      erroresAlFormulario(error, setError, Object.keys(indemnizacionSchema.shape), 'No se pudo registrar la indemnización'))

  return (
    <FormModal
      opened
      onClose={onClose}
      title="Registrar la indemnización"
      onSubmit={handleSubmit(enviar)}
      submitLabel="Registrar la indemnización"
      submitting={registrar.isPending}
      size="md"
    >
      <Stack gap="sm">
        {/* La consecuencia, antes de registrarla: antes la decía un confirmar
            aparte, después de llenar los campos. */}
        <Alert variant="light" color="amber" icon={<IconAlertTriangle size={16} />}>
          Lo que pagó Financiero, con la resolución que la dispuso: el valor y su tope los calcula él. Quien la
          cobra no reingresa al sector público mientras no la devuelva (Mandato Constituyente 2, art. 8).
        </Alert>
        <Grid>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="concepto"
              control={control}
              render={({ field }) => (
                <Select
                  label="Concepto"
                  withAsterisk={obligatorio('concepto')}
                  data={Object.entries(conceptos).map(([value, label]) => ({ value, label }))}
                  allowDeselect={false}
                  error={errors.concepto?.message}
                  {...contained}
                  value={field.value ?? null}
                  onChange={field.onChange}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="monto"
              control={control}
              render={({ field }) => (
                <NumberInput
                  label="Monto pagado"
                  withAsterisk={obligatorio('monto')}
                  min={0}
                  decimalScale={2}
                  prefix="$ "
                  hideControls
                  error={errors.monto?.message}
                  {...contained}
                  value={field.value ?? ''}
                  onChange={(v) => field.onChange(numeroDe(v))}
                />
              )}
            />
          </Grid.Col>
        </Grid>
        <TextInput
          label="Resolución"
          withAsterisk={obligatorio('resolucion')}
          placeholder="Ej: GADPE-TH-2026-0145"
          error={errors.resolucion?.message}
          {...contained}
          {...register('resolucion')}
        />
      </Stack>
    </FormModal>
  )
}
