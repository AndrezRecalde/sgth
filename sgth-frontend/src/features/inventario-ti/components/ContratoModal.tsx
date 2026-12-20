'use client'

import { useState } from 'react'
import { Anchor, Button, Grid, Select, Stack, Text, TextInput, Textarea } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { IconPlus } from '@tabler/icons-react'
import { Controller, useFieldArray, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal, SectionHeading, SgthTable, notificar } from '@/components/ui'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { formatFecha, fromDateValueOrNull, toDateValue } from '@/lib/fecha'
import { BuscarServidorSelect } from '@/features/expediente/components/BuscarServidorSelect'
import { ZonaArchivo } from '@/features/expediente/components/ZonaArchivo'
import { TIPOS_CONTRATO } from '../constants/contratos'
import { useArchivoContrato, useCatalogoMutations } from '../hooks/useCatalogosInventario'
import { contratoSchema, type ContratoFormData } from '../schemas/contrato.schema'
import { catalogosService } from '../services/catalogosService'
import type { ContratoVigencia, TipoContrato } from '../services/tipos'
import { columnasCronograma } from './cronograma.columns'

const CAMPOS = ['proceso', 'tipo_contrato', 'proveedor', 'objeto', 'administrador_id', 'fecha_inicio', 'fecha_fin', 'observaciones', 'cronograma']

interface Props {
  opened: boolean
  onClose: () => void
  contrato: ContratoVigencia | null
}

/**
 * El contrato de vigencia tecnológica de un proceso de compra, con su tipo de
 * procedimiento, su cronograma y su PDF (2026-12-18).
 */
export function ContratoModal({ opened, onClose, contrato }: Props) {
  return opened ? <Formulario onClose={onClose} contrato={contrato} /> : null
}

function Formulario({ onClose, contrato }: Omit<Props, 'opened'>) {
  const contained = useContainedInput()
  const { guardar } = useCatalogoMutations('contrato', catalogosService.contrato)
  const { subir, abrir } = useArchivoContrato()
  // El PDF se sube después de guardar. Si el contrato se guardó y el PDF no,
  // el siguiente intento corrige ese contrato en vez de registrarlo otra vez.
  const [guardadoId, setGuardadoId] = useState(contrato?.id)
  const { register, control, handleSubmit, setError, formState: { errors } } = useForm<ContratoFormData>({
    resolver: zodResolver(contratoSchema),
    defaultValues: {
      proceso: contrato?.proceso ?? '',
      tipo_contrato: contrato?.tipo_contrato ?? '',
      archivo: null,
      proveedor: contrato?.proveedor ?? '',
      objeto: contrato?.objeto ?? '',
      administrador_id: contrato?.administrador_id ?? null,
      fecha_inicio: contrato?.fecha_inicio ?? '',
      fecha_fin: contrato?.fecha_fin ?? '',
      observaciones: contrato?.observaciones ?? '',
      cronograma: (contrato?.cronograma ?? []).map((c) => ({ fecha_desde: c.fecha_desde, fecha_hasta: c.fecha_hasta, descripcion: c.descripcion ?? '' })),
    },
  })
  const { fields, append, remove } = useFieldArray({ control, name: 'cronograma' })
  // El aviso del backend es del administrador guardado: si se elige otro, se sabrá al guardar.
  const administrador = useWatch({ control, name: 'administrador_id' })
  const aviso = contrato?.administrador_id && administrador === contrato.administrador_id ? contrato.aviso_administrador : null

  const nulo = (v: string) => (v.trim() === '' ? null : v.trim())
  const enviar = async (v: ContratoFormData) => {
    let id = guardadoId
    try {
      const guardado = await guardar.mutateAsync({
        id,
        data: {
          proceso: v.proceso, tipo_contrato: v.tipo_contrato as TipoContrato,
          proveedor: nulo(v.proveedor), objeto: nulo(v.objeto),
          administrador_id: v.administrador_id, fecha_inicio: nulo(v.fecha_inicio), fecha_fin: nulo(v.fecha_fin),
          observaciones: nulo(v.observaciones),
          cronograma: v.cronograma.map((c) => ({ ...c, descripcion: nulo(c.descripcion) })),
        },
      }) as ContratoVigencia
      id = guardado.id
      setGuardadoId(guardado.id)
    } catch (e) {
      erroresAlFormulario(e, setError, CAMPOS, 'No se pudo guardar el contrato')
      return
    }

    if (v.archivo) {
      try {
        await subir.mutateAsync({ id, archivo: v.archivo })
      } catch (e) {
        erroresAlFormulario(e, setError, ['archivo'], null)
        return
      }
    }
    onClose()
  }

  const fecha = (campo: 'fecha_inicio' | 'fecha_fin', label: string) => (
    <Controller name={campo} control={control} render={({ field }) => (
      <DatePickerInput label={label} placeholder="Seleccionar fecha" valueFormat="DD/MM/YYYY" clearable
        error={errors[campo]?.message} {...contained}
        value={toDateValue(field.value)} onChange={(d) => field.onChange(fromDateValueOrNull(d) ?? '')} />
    )} />
  )

  return (
    <FormModal
      opened
      onClose={onClose}
      title={contrato ? 'Editar contrato' : 'Nuevo contrato'}
      onSubmit={handleSubmit(enviar)}
      submitLabel={contrato ? 'Guardar cambios' : 'Registrar contrato'}
      submitting={guardar.isPending || subir.isPending}
      closeOnClickOutside={false}
      size="xl"
    >
      <Stack gap="md">
        <Grid>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Proceso de compra" placeholder="Ej.: SIE-GADPE-018-2021" withAsterisk
              error={errors.proceso?.message} {...contained} {...register('proceso')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller name="tipo_contrato" control={control} render={({ field }) => (
              <Select label="Tipo de contrato" placeholder="Seleccionar" withAsterisk data={TIPOS_CONTRATO}
                error={errors.tipo_contrato?.message} {...contained}
                value={field.value || null} onChange={(t) => field.onChange(t ?? '')} />
            )} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Proveedor" placeholder="Razón social"
              error={errors.proveedor?.message} {...contained} {...register('proveedor')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller name="administrador_id" control={control} render={({ field }) => (
              <BuscarServidorSelect label="Administrador del contrato" value={field.value}
                onChange={field.onChange} error={errors.administrador_id?.message} />
            )} />
            {aviso && <Text size="xs" c={SEMANTIC_COLOR.warning} mt={4}>{aviso} No se podrá escalar un ticket al proveedor de este contrato.</Text>}
          </Grid.Col>
          <Grid.Col span={{ base: 6, sm: 6 }}>{fecha('fecha_inicio', 'Inicio')}</Grid.Col>
          <Grid.Col span={{ base: 6, sm: 6 }}>{fecha('fecha_fin', 'Fin')}</Grid.Col>
          <Grid.Col span={12}>
            <Textarea label="Objeto" placeholder="Opcional. Qué cubre el contrato" autosize minRows={2}
              error={errors.objeto?.message} {...contained} {...register('objeto')} />
          </Grid.Col>
        </Grid>

        <SectionHeading title="Contrato firmado" />
        {contrato?.archivo && (
          <Text size="sm" c="dimmed">
            Ya tiene {contrato.archivo.nombre}
            {contrato.archivo.subido_en ? `, subido el ${formatFecha(contrato.archivo.subido_en)}` : ''}.{' '}
            <Anchor component="button" type="button" size="sm"
              onClick={() => abrir.mutate({ id: contrato.id, proceso: contrato.proceso, nombre: contrato.archivo?.nombre ?? `contrato-${contrato.proceso}.pdf` })}>
              Abrirlo
            </Anchor>
            . Si sube otro, lo reemplaza.
          </Text>
        )}
        <Controller name="archivo" control={control} render={({ field }) => (
          <ZonaArchivo
            value={field.value}
            onChange={field.onChange}
            error={errors.archivo?.message}
            onRechazo={(m) => notificar.error('El contrato no sirve', m)}
            accept={['application/pdf']}
            maxMb={20}
            formatos="PDF — máx. 20 MB"
          />
        )} />

        <SectionHeading
          title="Cronograma de mantenimientos"
          action={<Button variant="subtle" size="xs" leftSection={<IconPlus size={14} />}
            onClick={() => append({ fecha_desde: '', fecha_hasta: '', descripcion: '' })}>Agregar ventana</Button>}
        />
        <SgthTable
          records={fields}
          columns={columnasCronograma({ control, errors, contained, quitar: remove })}
          minHeight={100}
          noRecordsText="Sin ventanas de mantenimiento. Agregue las que fija el contrato."
        />
      </Stack>
    </FormModal>
  )
}
