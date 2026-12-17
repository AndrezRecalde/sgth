'use client'

import { Grid, MultiSelect, Select, Switch, TextInput, Textarea } from '@mantine/core'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useTodasUnidades } from '@/features/estructura/hooks/useUnidades'
import { direccionesParaElegir } from '@/features/estructura/utils/unidadesPorDireccion'
import { useUbicaciones } from '../hooks/useCatalogosInventario'
import { useConstatacionMutations } from '../hooks/useConstataciones'
import { CAMPOS_CONSTATACION, constatacionSchema, type ConstatacionFormData } from '../schemas/constatacion.schema'
import type { Constatacion } from '../services/constatacionesService'

interface Props {
  opened: boolean
  onClose: () => void
  onCreada: (c: Constatacion) => void
}

/**
 * Abrir una constatación: qué lugar se recorre, si es el piso entero o solo
 * algunas unidades, y si Activos Fijos y Bodega va en el recorrido (su
 * responsable firma el acta).
 *
 * En el GADPE se constata la dirección entera con sus subunidades, a veces dos
 * del mismo piso a la vez: por eso se eligen solo direcciones, una o varias.
 * Antes había una sola unidad opcional, de cualquier nivel, y vacía quería
 * decir «todo el piso» sin que se viera (2026-12-17).
 */
export function NuevaConstatacionModal({ opened, ...props }: Props) {
  return opened ? <Formulario {...props} /> : null
}

function Formulario({ onClose, onCreada }: Omit<Props, 'opened'>) {
  const contained = useContainedInput()
  const { data: ubicaciones = [] } = useUbicaciones()
  const { data: unidades = [] } = useTodasUnidades()
  const { crear } = useConstatacionMutations()
  const { register, control, handleSubmit, setError, formState: { errors } } = useForm<ConstatacionFormData>({
    resolver: zodResolver(constatacionSchema),
    defaultValues: { nombre: '', por_unidades: false, unidades: [], participa_activos_fijos: false, observaciones: '' },
  })
  const porUnidades = useWatch({ control, name: 'por_unidades' })

  const enviar = ({ por_unidades, unidades, ...v }: ConstatacionFormData) =>
    crear.mutateAsync({ ...v, unidades: por_unidades ? unidades : [], observaciones: v.observaciones || null })
      .then((c) => { onClose(); onCreada(c) })
      .catch((e) => erroresAlFormulario(e, setError, CAMPOS_CONSTATACION, 'No se pudo abrir la constatación'))

  return (
    <FormModal opened onClose={onClose} title="Nueva constatación física" onSubmit={handleSubmit(enviar)}
      submitLabel="Abrir constatación" submitting={crear.isPending}>
      <Grid>
        <Grid.Col span={12}>
          <TextInput label="Nombre" placeholder="Ej.: Piso 3, octubre de 2026" withAsterisk
            error={errors.nombre?.message} {...contained} {...register('nombre')} />
        </Grid.Col>
        <Grid.Col span={12}>
          <Controller name="ubicacion_id" control={control} render={({ field }) => (
            <Select label="Ubicación que se recorre" placeholder="Sede y piso" withAsterisk searchable {...contained}
              description="Se esperan los equipos que el sistema tiene en ella."
              error={errors.ubicacion_id?.message}
              data={ubicaciones.map((u) => ({ value: String(u.id), label: u.nombre }))}
              value={field.value ? String(field.value) : null} onChange={(v) => field.onChange(v ? Number(v) : undefined)} />
          )} />
        </Grid.Col>
        <Grid.Col span={12}>
          <Controller name="por_unidades" control={control} render={({ field }) => (
            <Switch label="Solo algunas unidades" checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)}
              description={field.value
                ? 'Se esperan solo los equipos de las unidades que elija, con los de sus subunidades.'
                : 'Se recorre todo el piso: se esperan todos los equipos que el sistema tiene en la ubicación.'} />
          )} />
        </Grid.Col>
        {porUnidades && (
          <Grid.Col span={12}>
            <Controller name="unidades" control={control} render={({ field }) => (
              <MultiSelect label="Unidades" placeholder={field.value.length ? undefined : 'Una o varias'} withAsterisk searchable clearable {...contained}
                description="Cada una incluye sus subunidades."
                error={errors.unidades?.message}
                data={direccionesParaElegir(unidades)}
                value={field.value.map(String)} onChange={(v) => field.onChange(v.map(Number))} />
            )} />
          </Grid.Col>
        )}
        <Grid.Col span={12}>
          <Controller name="participa_activos_fijos" control={control} render={({ field }) => (
            <Switch label="Participa Activos Fijos y Bodega" checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)}
              description={field.value
                ? 'Su responsable firma el acta junto a TIC. Se puede cambiar mientras la constatación siga en curso.'
                : 'El acta lleva solo las firmas de TIC. Se puede cambiar mientras la constatación siga en curso.'} />
          )} />
        </Grid.Col>
        <Grid.Col span={12}>
          <Textarea label="Observaciones" placeholder="Opcional" autosize minRows={2}
            error={errors.observaciones?.message} {...contained} {...register('observaciones')} />
        </Grid.Col>
      </Grid>
    </FormModal>
  )
}
