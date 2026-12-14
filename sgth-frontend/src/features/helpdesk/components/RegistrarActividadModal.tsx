'use client'

import { Alert, Grid, Input, SegmentedControl, Stack, Switch, Text, TextInput, Textarea } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { IconInfoCircle } from '@tabler/icons-react'
import { Controller, useForm, useWatch, type DefaultValues } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal, notificar } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { fromDateValue, hoyIso, toDateValue } from '@/lib/fecha'
import { ZonaArchivo } from '@/features/expediente/components/ZonaArchivo'
import { BuscarEquipoSelect } from '@/features/inventario-ti/components/BuscarEquipoSelect'
import { ADJUNTOS_TICKET, MEDIOS_PEDIDO, REFERENCIA_PEDIDO } from '../constants/estados'
import { useCatalogosHelpdesk } from '../hooks/useTickets'
import { useTicketTicMutations } from '../hooks/useTicketsTic'
import { actividadSchema, type ActividadFormData } from '../schemas/ticket.schema'
import type { Ticket } from '../services/tipos'

const CAMPOS = [
  'asunto', 'descripcion', 'medio_pedido', 'referencia_pedido', 'pedido_en', 'bien_informatico_id', 'archivo', 'realizada_en', 'solucion',
] as const

/**
 * Lo que el Jefe de TIC le pidió al técnico de palabra, por correo o por
 * memorando (2026-12-14). Queda a nombre de quien la registra, con el jefe
 * como solicitante: en proceso, o ya realizada con el día en que la hizo, que
 * es el que lleva su informe de Actividades de soporte.
 */
export function RegistrarActividadModal({ opened, onClose, onCreado }: { opened: boolean; onClose: () => void; onCreado: (t: Ticket) => void }) {
  return opened ? <Formulario onClose={onClose} onCreado={onCreado} /> : null
}

function Formulario({ onClose, onCreado }: { onClose: () => void; onCreado: (t: Ticket) => void }) {
  const contained = useContainedInput()
  const { registrarActividad } = useTicketTicMutations()
  const { data: catalogos } = useCatalogosHelpdesk()
  const jefe = catalogos?.jefe_tic
  const hoy = hoyIso()
  const valores: DefaultValues<ActividadFormData> = {
    asunto: '', descripcion: '', referencia_pedido: '', pedido_en: hoy, bien_informatico_id: null, archivo: null,
    realizada: false, realizada_en: hoy, solucion: '',
  }
  const { register, control, handleSubmit, setError, formState: { errors } } = useForm<ActividadFormData>({
    resolver: zodResolver(actividadSchema),
    defaultValues: valores,
  })
  const medio = useWatch({ control, name: 'medio_pedido' })
  const realizada = useWatch({ control, name: 'realizada' })
  const pedidoEn = useWatch({ control, name: 'pedido_en' })
  const referencia = medio ? REFERENCIA_PEDIDO[medio] : null

  const enviar = (v: ActividadFormData) =>
    registrarActividad.mutateAsync({
      asunto: v.asunto, descripcion: v.descripcion, medio_pedido: v.medio_pedido,
      referencia_pedido: referencia && v.referencia_pedido ? v.referencia_pedido : null,
      pedido_en: v.pedido_en, bien_informatico_id: v.bien_informatico_id, archivo: v.archivo,
      realizada: v.realizada, realizada_en: v.realizada_en, solucion: v.solucion || null,
    }).then((t) => { onClose(); onCreado(t) })
      .catch((e) => erroresAlFormulario(e, setError, [...CAMPOS], 'No se pudo registrar la actividad'))

  return (
    <FormModal opened onClose={onClose} title="Registrar una actividad relevante" onSubmit={handleSubmit(enviar)}
      submitLabel="Registrar" submitting={registrarActividad.isPending} submitDisabled={!jefe} size="lg">
      <Stack gap="md">
        <Alert color={SEMANTIC_COLOR[jefe ? 'info' : 'warning']} variant="light" icon={<IconInfoCircle size={18} />}>
          {jefe
            ? <>La pidió <b>{jefe.nombre}</b>, Jefe de la Unidad de TIC. Queda a su nombre, sin SLA, y al resolverla se cierra sola y va en su informe de actividades.</>
            : 'La Unidad de TIC no tiene jefe en la estructura orgánica: Talento Humano debe registrarlo antes de anotar actividades relevantes.'}
        </Alert>
        <Grid>
          <Grid.Col span={12}>
            <TextInput label="Asunto" placeholder="Ej.: Respaldo de los buzones de Comunicación" withAsterisk
              error={errors.asunto?.message} {...contained} {...register('asunto')} />
          </Grid.Col>
          <Grid.Col span={12}>
            <Textarea label="¿Qué le pidieron?" placeholder="Lo que encargó el jefe: qué, para quién y para cuándo" withAsterisk
              autosize minRows={3} error={errors.descripcion?.message} {...contained} {...register('descripcion')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 7 }}>
            <Controller name="medio_pedido" control={control} render={({ field }) => (
              <Input.Wrapper label="¿Cómo se la pidió?" withAsterisk error={errors.medio_pedido?.message}>
                <SegmentedControl fullWidth data={MEDIOS_PEDIDO} value={field.value ?? ''} mt={4}
                  onChange={(v) => field.onChange(MEDIOS_PEDIDO.find((m) => m.value === v)?.value)} />
              </Input.Wrapper>
            )} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 5 }}>
            <Controller name="pedido_en" control={control} render={({ field }) => (
              <DatePickerInput label="¿Cuándo?" valueFormat="DD/MM/YYYY" withAsterisk maxDate={new Date()} {...contained}
                value={toDateValue(field.value)} onChange={(d) => field.onChange(fromDateValue(d ?? null))}
                error={errors.pedido_en?.message} />
            )} />
          </Grid.Col>
          {referencia && (
            <Grid.Col span={12}>
              <TextInput label={referencia.etiqueta} placeholder={referencia.ejemplo} error={errors.referencia_pedido?.message}
                {...contained} {...register('referencia_pedido')} />
            </Grid.Col>
          )}
          <Grid.Col span={12}>
            <Controller name="bien_informatico_id" control={control} render={({ field }) => (
              <BuscarEquipoSelect label="Equipo" soloPrincipales={false} placeholder="Opcional: código, serie o modelo"
                value={field.value} onChange={field.onChange} error={errors.bien_informatico_id?.message} />
            )} />
          </Grid.Col>
          <Grid.Col span={12}>
            <Controller name="archivo" control={control} render={({ field }) => (
              <ZonaArchivo value={field.value} onChange={field.onChange} error={errors.archivo?.message}
                onRechazo={(m) => notificar.error('El archivo no sirve', m)}
                accept={ADJUNTOS_TICKET.mimes} maxMb={ADJUNTOS_TICKET.maxMb} formatos={ADJUNTOS_TICKET.formatos} />
            )} />
            <Text size="xs" c="dimmed" mt={4}>Opcional: el correo o el memorando en PDF, o una captura.</Text>
          </Grid.Col>
          <Grid.Col span={12}>
            <Controller name="realizada" control={control} render={({ field }) => (
              <Switch label="Ya la realicé" description="Se registra hecha y cerrada, con el día en que la hizo"
                checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
            )} />
          </Grid.Col>
          {realizada && (
            <>
              <Grid.Col span={{ base: 12, sm: 5 }}>
                {/* De este mes y no antes del pedido: lo anterior ya va en informes entregados. */}
                <Controller name="realizada_en" control={control} render={({ field }) => (
                  <DatePickerInput label="Día en que la realizó" valueFormat="DD/MM/YYYY" withAsterisk {...contained}
                    minDate={toDateValue(pedidoEn > `${hoy.slice(0, 8)}01` ? pedidoEn : `${hoy.slice(0, 8)}01`) ?? undefined} maxDate={new Date()}
                    value={toDateValue(field.value)} onChange={(d) => field.onChange(d ? fromDateValue(d) : null)}
                    error={errors.realizada_en?.message} />
                )} />
              </Grid.Col>
              <Grid.Col span={12}>
                <Textarea label="¿Qué hizo?" placeholder="Lo realizado y cómo quedó" withAsterisk autosize minRows={2}
                  error={errors.solucion?.message} {...contained} {...register('solucion')} />
              </Grid.Col>
            </>
          )}
        </Grid>
      </Stack>
    </FormModal>
  )
}
