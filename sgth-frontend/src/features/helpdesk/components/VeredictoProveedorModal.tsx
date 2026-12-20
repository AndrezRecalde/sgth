'use client'

import { Grid, Radio, Select, Stack, Text, TextInput, Textarea } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal, notificar } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { fromDateValue, hoyIso, toDateValue } from '@/lib/fecha'
import { ZonaArchivo } from '@/features/expediente/components/ZonaArchivo'
import { ESTADOS_EQUIPO_TRAS_PROVEEDOR, INFORME_PROVEEDOR, VEREDICTOS, resuelveElTicket } from '../constants/proveedor'
import { useProveedorMutations } from '../hooks/useProveedorTicket'
import { veredictoSchema, type VeredictoFormData } from '../schemas/proveedor.schema'
import type { Ticket } from '../services/tipos'

const CAMPOS = ['veredicto', 'resolucion_proveedor', 'atendido_en', 'tecnico_proveedor', 'estado_equipo', 'informe']

/**
 * Lo que dijo el proveedor (§4.6), lo registra el administrador del contrato
 * o el jefe de TIC. Atendido o reemplazado: el ticket queda resuelto, con un
 * correctivo del proveedor en la ficha del equipo; no cubierto o sin arreglo:
 * vuelve al técnico. La fecha es la de hoy en la hora local: en UTC, después
 * de las 19:00 ya es mañana y el backend la rechazaría.
 */
export function VeredictoProveedorModal({ ticket, onClose }: { ticket: Ticket; onClose: () => void }) {
  const contained = useContainedInput()
  const { veredicto } = useProveedorMutations()
  const { register, control, handleSubmit, setError, formState: { errors } } = useForm<VeredictoFormData>({
    resolver: zodResolver(veredictoSchema),
    // Sin veredicto de entrada: lo elige quien leyó el informe del proveedor.
    defaultValues: { veredicto: null, resolucion_proveedor: '', atendido_en: hoyIso(), tecnico_proveedor: '', estado_equipo: null, informe: null },
  })
  const { obligatorio } = useCamposObligatorios(veredictoSchema, control)
  const elegido = useWatch({ control, name: 'veredicto' })
  const resuelve = resuelveElTicket(elegido)

  const enviar = (v: VeredictoFormData) => {
    if (!v.veredicto) return
    return veredicto.mutateAsync({ id: ticket.id, data: {
      veredicto: v.veredicto, resolucion_proveedor: v.resolucion_proveedor, atendido_en: v.atendido_en,
      tecnico_proveedor: v.tecnico_proveedor || null, estado_equipo: resuelve ? v.estado_equipo : null, informe: v.informe,
    } }).then(onClose)
      .catch((e) => erroresAlFormulario(e, setError, CAMPOS, 'No se pudo registrar el veredicto del proveedor'))
  }

  return (
    <FormModal opened onClose={onClose} title={`Veredicto del proveedor · ${ticket.folio}`} onSubmit={handleSubmit(enviar)}
      submitLabel="Registrar el veredicto" submitting={veredicto.isPending} closeOnClickOutside={false} size="lg">
      <Stack gap="md">
        <Controller name="veredicto" control={control} render={({ field }) => (
          <Radio.Group label="Qué dijo el proveedor" withAsterisk={obligatorio('veredicto')} value={field.value ?? null}
            onChange={(v) => field.onChange(v)} error={errors.veredicto?.message}>
            <Stack gap="xs" mt={6}>
              {VEREDICTOS.map((o) => <Radio key={o.value} value={o.value} label={o.label} description={o.description} />)}
            </Stack>
          </Radio.Group>
        )} />

        <Textarea label="Resolución del proveedor" withAsterisk={obligatorio('resolucion_proveedor')} autosize minRows={3}
          placeholder="Qué hizo o qué dijo el proveedor. Va en la constancia."
          error={errors.resolucion_proveedor?.message} {...contained} {...register('resolucion_proveedor')} />

        <Grid>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller name="atendido_en" control={control} render={({ field }) => (
              <DatePickerInput label="Cuándo atendió" withAsterisk={obligatorio('atendido_en')} valueFormat="DD/MM/YYYY" maxDate={new Date()}
                {...contained} error={errors.atendido_en?.message}
                value={toDateValue(field.value)} onChange={(d) => field.onChange(fromDateValue(d))} />
            )} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Quién atendió por el proveedor" withAsterisk={obligatorio('tecnico_proveedor')} placeholder="Nombre de su técnico"
              error={errors.tecnico_proveedor?.message} {...contained} {...register('tecnico_proveedor')} />
          </Grid.Col>
          {resuelve && (
            <Grid.Col span={{ base: 12, sm: 6 }}>
              <Controller name="estado_equipo" control={control} render={({ field }) => (
                <Select label="Cómo queda el equipo" placeholder="Como estaba" clearable data={ESTADOS_EQUIPO_TRAS_PROVEEDOR}
                  {...contained} error={errors.estado_equipo?.message} value={field.value} onChange={(v) => field.onChange(v)} />
              )} />
            </Grid.Col>
          )}
        </Grid>

        <Stack gap={4}>
          <Text size="sm" fw={500}>Informe técnico del proveedor</Text>
          <Controller name="informe" control={control} render={({ field }) => (
            <ZonaArchivo value={field.value} onChange={field.onChange} error={errors.informe?.message}
              onRechazo={(m) => notificar.error('El informe no sirve', m)}
              accept={INFORME_PROVEEDOR.mimes} maxMb={INFORME_PROVEEDOR.maxMb} formatos={`Opcional · ${INFORME_PROVEEDOR.formatos}`} />
          )} />
        </Stack>

        {elegido && (
          <Text size="sm" c={resuelve ? 'dimmed' : SEMANTIC_COLOR.warning}>
            {resuelve
              ? 'El ticket queda resuelto y el mantenimiento correctivo del proveedor, en la ficha del equipo. El usuario confirmará la solución.'
              : `El ticket vuelve a ${ticket.tecnico?.nombre ?? 'su técnico'}, que recibe el aviso por correo.`}
          </Text>
        )}
      </Stack>
    </FormModal>
  )
}
