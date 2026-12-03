'use client'

import { Alert, FileInput, Grid, NumberInput, Stack, Text, Textarea, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { IconInfoCircle } from '@tabler/icons-react'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { avisoDeEspera, formatFecha, fromDateValue, toDateValue } from '@/lib/fecha'
import { useGuardarActaFiniquito } from '../hooks/useTerminacionesObreros'
import { actaFiniquitoSchema, type ActaFiniquitoFormData } from '../schemas/actaFiniquito.schema'
import { nombreDelObrero, type TerminacionObrero } from '../services/terminacionObreroService'
import { numeroDe } from '@/lib/numero'

interface Props {
  terminacion: TerminacionObrero | null
  onClose: () => void
}

/**
 * El acta de finiquito de un obrero (fase 4.5). Se genera y se legaliza en el
 * sistema del Ministerio del Trabajo: aquí se registra su número, su fecha y lo
 * pagado, y el PDF si se tiene.
 */
export function ActaFiniquitoModal({ terminacion, onClose }: Props) {
  // Se monta al abrir: arranca con el acta de esa terminación sin resetear el
  // formulario desde un efecto.
  return terminacion ? <FormularioActa key={terminacion.movimiento_id} terminacion={terminacion} onClose={onClose} /> : null
}

function FormularioActa({ terminacion, onClose }: { terminacion: TerminacionObrero; onClose: () => void }) {
  const contained = useContainedInput()
  const guardar = useGuardarActaFiniquito(Boolean(terminacion.acta))
  const acta = terminacion.acta

  const {
    control, register, handleSubmit, setError, formState: { errors },
  } = useForm<ActaFiniquitoFormData>({
    resolver: zodResolver(actaFiniquitoSchema),
    defaultValues: {
      numero: acta?.numero ?? '',
      fecha: acta?.fecha?.split('T')[0] ?? fromDateValue(new Date()),
      valor_pagado: acta ? Number(acta.valor_pagado) : undefined,
      observacion: acta?.observacion ?? '',
      archivo: null,
    },
  })
  // El asterisco de cada campo, del esquema que lo valida (observación O1).
  const { obligatorio } = useCamposObligatorios(actaFiniquitoSchema, control)

  /*
  | El acta es posterior a la terminación y no se fecha en el futuro. Si la
  | terminación todavía no rige, entre las dos reglas no queda ningún día: el
  | calendario salía sin un solo día elegible y sin decir desde cuándo (N13).
  */
  const desde = terminacion.fecha_efectiva?.slice(0, 10)
  const espera = avisoDeEspera(desde)

  const enviar = async (v: ActaFiniquitoFormData) => {
    try {
      await guardar.mutateAsync({
        movimientoId: terminacion.movimiento_id,
        data: { ...v, observacion: v.observacion?.trim() || null },
      })
      onClose()
    } catch (error) {
      const campos = erroresDeCampo(error)
      for (const campo of ['numero', 'fecha', 'valor_pagado', 'observacion', 'archivo'] as const) {
        if (campos?.[campo]) setError(campo, { type: 'server', message: campos[campo] })
      }
    }
  }

  return (
    <FormModal
      opened
      onClose={onClose}
      title={acta ? 'Corregir acta de finiquito' : 'Registrar acta de finiquito'}
      onSubmit={handleSubmit(enviar)}
      submitLabel={acta ? 'Guardar cambios' : 'Registrar acta'}
      submitting={guardar.isPending}
      // Sin día válido no hay nada que enviar: el botón no promete lo que el
      // servidor va a rechazar.
      submitDisabled={Boolean(espera)}
    >
      <Stack gap="sm">
        <Text size="sm" c="dimmed">
          {nombreDelObrero(terminacion.servidor)} — {terminacion.causal_etiqueta}, desde el{' '}
          {formatFecha(terminacion.fecha_efectiva)} ({terminacion.codigo_registro})
        </Text>

        <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
          El acta se genera y se legaliza en el sistema del Ministerio del Trabajo:
          registre aquí su número, su fecha y lo que se pagó.
        </Alert>

        {espera && (
          <Alert variant="light" color="amber" icon={<IconInfoCircle size={16} />}>
            La terminación rige desde el {formatFecha(desde)}, y el acta es posterior
            a ella. {espera}
          </Alert>
        )}

        <Grid>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput
              label="Acta N.º"
              withAsterisk={obligatorio('numero')}
              error={errors.numero?.message}
              {...contained}
              {...register('numero')}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="fecha"
              control={control}
              render={({ field }) => (
                <DatePickerInput
                  label="Fecha del acta"
                  withAsterisk={obligatorio('fecha')}
                  valueFormat="DD/MM/YYYY"
                  // El límite de abajo es la terminación: antes no hubo nada
                  // que liquidar. Faltaba, y el rechazo llegaba del servidor.
                  minDate={toDateValue(desde) ?? undefined}
                  maxDate={new Date()}
                  disabled={Boolean(espera)}
                  error={errors.fecha?.message}
                  {...contained}
                  value={toDateValue(field.value)}
                  onChange={(v) => field.onChange(fromDateValue(v))}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="valor_pagado"
              control={control}
              render={({ field }) => (
                <NumberInput
                  label="Valor pagado"
                  withAsterisk={obligatorio('valor_pagado')}
                  description="El que dice el acta: la liquidación la calcula Financiero."
                  min={0}
                  decimalScale={2}
                  hideControls
                  error={errors.valor_pagado?.message}
                  {...contained}
                  value={field.value ?? ''}
                  onChange={(v) => field.onChange(numeroDe(v))}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="archivo"
              control={control}
              render={({ field }) => (
                <FileInput
                  label="PDF del acta"
                  withAsterisk={obligatorio('archivo')}
                  placeholder={acta?.tiene_documento ? 'Reemplazar el adjunto' : 'Opcional'}
                  accept="application/pdf"
                  clearable
                  error={errors.archivo?.message}
                  {...contained}
                  value={field.value ?? null}
                  onChange={field.onChange}
                />
              )}
            />
          </Grid.Col>
        </Grid>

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
