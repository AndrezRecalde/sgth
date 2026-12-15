'use client'

import { Grid, NumberInput, SegmentedControl, Select, Stack, Text, TextInput, Textarea } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useAuth } from '@/hooks/useAuth'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { fromDateValueOrNull, hoyIso, toDateValue } from '@/lib/fecha'
import { useCatalogosFormulario } from '../hooks/useCatalogosInventario'
import { useMantenimientoMutations, useTecnicosTic, useTicketRecienteDelEquipo } from '../hooks/useMantenimientos'
import { mantenimientoSchema, type MantenimientoFormData } from '../schemas/mantenimiento.schema'
import type { BienInformatico } from '../services/tipos'
import { AvisoTicketReciente } from './AvisoTicketReciente'
import { BuscarEquipoSelect } from './BuscarEquipoSelect'
import { numeroDe } from '@/lib/numero'

const TIPOS = [
  { value: 'correctivo', label: 'Correctivo (reparación)' },
  { value: 'preventivo', label: 'Preventivo' },
  { value: 'repotenciacion', label: 'Repotenciación (mejora)' },
]

const ESTADOS = [
  { value: 'disponible', label: 'Vuelve al servicio' },
  { value: 'en_mantenimiento', label: 'Sigue en mantenimiento' },
  { value: 'en_garantia', label: 'Queda con el proveedor' },
]

interface Props {
  opened: boolean
  onClose: () => void
  /** El equipo de la ficha; sin él, se busca. */
  bien?: BienInformatico | null
}

/**
 * Registrar lo que se le hizo a un equipo, y en qué estado queda. El jefe y el
 * coordinador, a nombre de cualquier técnico y de cualquier fecha; el técnico
 * (2026-12-14), a su nombre y de este mes: lo anterior ya va en informes de
 * actividades entregados. Lo valida también el backend.
 *
 * Al elegir el equipo avisa si tiene un ticket resuelto en los últimos 7 días
 * (2026-12-15), para no registrar dos veces el mismo trabajo.
 */
export function MantenimientoModal({ opened, ...props }: Props) {
  return opened ? <Formulario {...props} /> : null
}

function Formulario({ onClose, bien }: Omit<Props, 'opened'>) {
  const contained = useContainedInput()
  const { usuario, hasPermiso } = useAuth()
  const controla = hasPermiso('gestionar-inventario-ti')
  const { registrar } = useMantenimientoMutations()
  const { data: catalogos } = useCatalogosFormulario()
  const { data: tecnicos = [] } = useTecnicosTic(controla)
  const hoy = hoyIso()

  const { register, control, handleSubmit, setError, setValue, formState: { errors } } = useForm<MantenimientoFormData>({
    resolver: zodResolver(mantenimientoSchema),
    defaultValues: {
      bien_informatico_id: bien?.id ?? Number.NaN, tipo_mantenimiento: 'correctivo', realizado_por: 'tic',
      contrato_vigencia_id: bien?.contrato_vigencia_id ?? null, fecha_mantenimiento: hoy,
      tecnico_id: usuario?.id ?? null, descripcion: '', costo: 0, estado_equipo: null, ticket_id: null,
    },
  })
  const porProveedor = useWatch({ control, name: 'realizado_por' }) === 'proveedor'
  const equipoElegido = useWatch({ control, name: 'bien_informatico_id' })
  const { data: reciente } = useTicketRecienteDelEquipo(Number.isNaN(equipoElegido) ? null : equipoElegido)

  const enviar = (v: MantenimientoFormData) =>
    registrar.mutateAsync(v)
      .then(onClose)
      .catch((e) => erroresAlFormulario(e, setError, Object.keys(mantenimientoSchema.shape), null))

  const opcionNumero = (lista: { id: number; nombre?: string; proceso?: string }[]) =>
    lista.map((x) => ({ value: String(x.id), label: x.nombre ?? x.proceso ?? '' }))

  return (
    <FormModal opened onClose={onClose} title="Registrar mantenimiento" onSubmit={handleSubmit(enviar)}
      submitLabel="Registrar mantenimiento" submitting={registrar.isPending} size="lg">
      <Stack gap="md">
        {bien ? (
          <Text size="sm">Equipo <b>{bien.codigo_institucional}</b> · {[bien.tipo?.nombre, bien.marca?.nombre, bien.modelo].filter(Boolean).join(' ')}</Text>
        ) : (
          <Controller name="bien_informatico_id" control={control} render={({ field }) => (
            <BuscarEquipoSelect label="Equipo" required soloPrincipales={false} placeholder="Código, serie o modelo"
              value={Number.isNaN(field.value) ? null : field.value}
              onChange={(id) => {
                field.onChange(id ?? Number.NaN)
                // Otro equipo, otro ticket: la marca no se arrastra.
                setValue('ticket_id', null)
              }}
              error={errors.bien_informatico_id?.message} />
          )} />
        )}
        {reciente && (
          <Controller name="ticket_id" control={control} render={({ field }) => (
            <AvisoTicketReciente reciente={reciente} ligado={field.value === reciente.id}
              onLigar={(ligar) => field.onChange(ligar ? reciente.id : null)} />
          )} />
        )}
        {errors.ticket_id && <Text size="xs" c={SEMANTIC_COLOR.danger}>{errors.ticket_id.message}</Text>}
        <Controller name="realizado_por" control={control} render={({ field }) => (
          <SegmentedControl fullWidth value={field.value} onChange={field.onChange}
            data={[{ value: 'tic', label: 'Lo hizo TIC' }, { value: 'proveedor', label: 'Lo hizo el proveedor' }]} />
        )} />
        <Grid>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller name="tipo_mantenimiento" control={control} render={({ field }) => (
              <Select label="Tipo" data={TIPOS} allowDeselect={false} withAsterisk error={errors.tipo_mantenimiento?.message}
                {...contained} value={field.value} onChange={(v) => v && field.onChange(v)} />
            )} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller name="fecha_mantenimiento" control={control} render={({ field }) => (
              <DatePickerInput label="Fecha" valueFormat="DD/MM/YYYY" withAsterisk maxDate={hoy}
                minDate={controla ? undefined : `${hoy.slice(0, 8)}01`}
                error={errors.fecha_mantenimiento?.message} {...contained}
                value={toDateValue(field.value)} onChange={(d) => field.onChange(fromDateValueOrNull(d) ?? '')} />
            )} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            {porProveedor ? (
              <Controller name="contrato_vigencia_id" control={control} render={({ field }) => (
                <Select label="Contrato de vigencia" placeholder="El del equipo" data={opcionNumero(catalogos?.contratos ?? [])}
                  clearable searchable error={errors.contrato_vigencia_id?.message} {...contained}
                  value={field.value ? String(field.value) : null} onChange={(v) => field.onChange(v ? Number(v) : null)} />
              )} />
            ) : controla ? (
              <Controller name="tecnico_id" control={control} render={({ field }) => (
                <Select label="Técnico" data={opcionNumero(tecnicos)} searchable error={errors.tecnico_id?.message}
                  {...contained} value={field.value ? String(field.value) : null} onChange={(v) => field.onChange(v ? Number(v) : null)} />
              )} />
            ) : (
              <TextInput label="Técnico" value={usuario?.nombre_completo || usuario?.usuario_ti || ''} readOnly
                error={errors.tecnico_id?.message} {...contained} />
            )}
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller name="costo" control={control} render={({ field }) => (
              <NumberInput label="Costo (USD)" min={0} decimalScale={2} hideControls error={errors.costo?.message}
                {...contained} value={field.value} onChange={(v) => field.onChange(numeroDe(v) ?? 0)} />
            )} />
          </Grid.Col>
          <Grid.Col span={12}>
            <Textarea label="Qué se hizo" placeholder="Ej.: Cambio de la fuente de poder y limpieza interna." withAsterisk
              autosize minRows={2} error={errors.descripcion?.message} {...contained} {...register('descripcion')} />
          </Grid.Col>
          <Grid.Col span={12}>
            <Controller name="estado_equipo" control={control} render={({ field }) => (
              <Select label="El equipo queda" placeholder="Sin cambios en su estado" data={ESTADOS} clearable
                error={errors.estado_equipo?.message} {...contained} value={field.value} onChange={(v) => field.onChange(v)} />
            )} />
          </Grid.Col>
        </Grid>
      </Stack>
    </FormModal>
  )
}
