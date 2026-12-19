'use client'

import { Grid, Select, Switch, TextInput, Textarea } from '@mantine/core'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useConfiguracionMutations } from '../hooks/useConfiguracionHelpdesk'
import { useCatalogosHelpdesk } from '../hooks/useTickets'
import { categoriaSchema, type CategoriaFormData } from '../schemas/configuracion.schema'
import { configuracionHelpdeskService } from '../services/configuracionService'
import type { CategoriaTicketConfig } from '../services/tipos'
import { TIPOS_SOPORTE } from '../constants/soporte'

const CAMPOS = ['nombre', 'descripcion', 'es_hardware', 'tipo_soporte_sugerido', 'unidad_tic_id', 'activa']

interface Props {
  opened: boolean
  onClose: () => void
  categoria: CategoriaTicketConfig | null
}

/**
 * Una categoría de tickets, la subunidad de TIC que la atiende por defecto y,
 * desde el 2026-12-19, el tipo de soporte que sugiere al resolver.
 */
export function CategoriaTicketModal({ opened, ...props }: Props) {
  return opened ? <Formulario {...props} /> : null
}

function Formulario({ onClose, categoria }: Omit<Props, 'opened'>) {
  const contained = useContainedInput()
  const { data: catalogos } = useCatalogosHelpdesk()
  const { guardar } = useConfiguracionMutations('categoria', configuracionHelpdeskService.categoria)
  const { register, control, handleSubmit, setError, formState: { errors } } = useForm<CategoriaFormData>({
    resolver: zodResolver(categoriaSchema),
    defaultValues: {
      nombre: categoria?.nombre ?? '',
      descripcion: categoria?.descripcion ?? '',
      es_hardware: categoria?.es_hardware ?? false,
      tipo_soporte_sugerido: categoria?.tipo_soporte_sugerido && categoria.tipo_soporte_sugerido !== 'entrega_consumibles'
        ? categoria.tipo_soporte_sugerido : null,
      unidad_tic_id: categoria?.unidad_tic_id ?? null,
      activa: categoria?.activa ?? true,
    },
  })

  const enviar = (v: CategoriaFormData) =>
    guardar.mutateAsync({ id: categoria?.id, data: { ...v, descripcion: v.descripcion.trim() || null } })
      .then(onClose)
      .catch((e) => erroresAlFormulario(e, setError, CAMPOS, 'No se pudo guardar la categoría'))

  return (
    <FormModal
      opened
      onClose={onClose}
      title={categoria ? 'Editar categoría' : 'Nueva categoría'}
      onSubmit={handleSubmit(enviar)}
      submitLabel={categoria ? 'Guardar cambios' : 'Registrar categoría'}
      submitting={guardar.isPending}
    >
      <Grid>
        <Grid.Col span={12}>
          <TextInput label="Nombre" placeholder="Ej.: Telefonía IP" withAsterisk
            error={errors.nombre?.message} {...contained} {...register('nombre')} />
        </Grid.Col>
        <Grid.Col span={12}>
          <Textarea label="Descripción" placeholder="Opcional. Ayuda al usuario a elegirla" autosize minRows={2}
            error={errors.descripcion?.message} {...contained} {...register('descripcion')} />
        </Grid.Col>
        <Grid.Col span={12}>
          <Controller name="unidad_tic_id" control={control} render={({ field }) => (
            <Select label="Subunidad que la atiende" placeholder="Sin definir: la reparte la jefatura" clearable {...contained}
              description="Se propone al asignar; se puede cambiar en cada ticket."
              error={errors.unidad_tic_id?.message}
              data={(catalogos?.subunidades ?? []).map((u) => ({ value: String(u.id), label: u.nombre }))}
              value={field.value ? String(field.value) : null} onChange={(v) => field.onChange(v ? Number(v) : null)} />
          )} />
        </Grid.Col>
        <Grid.Col span={12}>
          <Controller name="tipo_soporte_sugerido" control={control} render={({ field }) => (
            <Select label="Tipo de soporte sugerido" placeholder="Sin sugerencia" clearable {...contained}
              description="Al resolver se muestra como pista; el técnico elige lo que hizo."
              error={errors.tipo_soporte_sugerido?.message}
              data={TIPOS_SOPORTE.map((t) => ({ value: t.value, label: t.label }))}
              value={field.value} onChange={(v) => field.onChange(TIPOS_SOPORTE.find((t) => t.value === v)?.value ?? null)} />
          )} />
        </Grid.Col>
        <Grid.Col span={12}>
          <Controller name="es_hardware" control={control} render={({ field }) => (
            <Switch label="Se trata de un equipo" description="Al resolver, TIC indica el equipo atendido o por qué no es del inventario."
              checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
          )} />
        </Grid.Col>
        {categoria && (
          <Grid.Col span={12}>
            <Controller name="activa" control={control} render={({ field }) => (
              <Switch label="Activa" description="Inactiva, deja de ofrecerse al abrir un ticket."
                checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
            )} />
          </Grid.Col>
        )}
      </Grid>
    </FormModal>
  )
}
