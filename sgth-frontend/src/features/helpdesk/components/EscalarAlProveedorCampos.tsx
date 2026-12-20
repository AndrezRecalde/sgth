'use client'

import { Alert, Select, Stack, Text, Textarea } from '@mantine/core'
import { IconAlertTriangle } from '@tabler/icons-react'
import { Controller, useWatch, type UseFormReturn } from 'react-hook-form'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { formatFecha } from '@/lib/fecha'
import { BuscarEquipoSelect } from '@/features/inventario-ti/components/BuscarEquipoSelect'
import { escalarProveedorSchema, type EscalarProveedorFormData } from '../schemas/proveedor.schema'
import type { Ticket } from '../services/tipos'
import type { ContratoParaEscalar } from '../services/tiposProveedor'

interface Props {
  ticket: Ticket
  form: UseFormReturn<EscalarProveedorFormData>
  contratos: ContratoParaEscalar[]
  cargando: boolean
}

/** Tipo, hasta cuándo rige y quién lo administra: lo que decide a cuál se escala. */
const detalleDe = (c: ContratoParaEscalar) => [
  c.tipo_contrato_etiqueta ?? 'Sin tipo',
  c.fecha_fin ? `hasta el ${formatFecha(c.fecha_fin)}` : 'sin fecha de fin',
  c.administrador ? `administra ${c.administrador}` : null,
].filter(Boolean).join(' · ')

/**
 * El nivel 3 de «Escalar» (§4.2): el contrato vigente, el del equipo elegido
 * de entrada, y el diagnóstico de TIC, que va en el requerimiento. Uno de otro
 * contrato se puede elegir —un contrato de servicio cubre equipos que no están
 * ligados a él—, con el aviso. Uno cuyo administrador no recibiría el correo
 * no se puede elegir, y dice por qué.
 */
export function EscalarAlProveedorCampos({ ticket, form, contratos, cargando }: Props) {
  const contained = useContainedInput()
  const { register, control, formState: { errors } } = form
  const { obligatorio } = useCamposObligatorios(escalarProveedorSchema, control)
  const elegidoId = useWatch({ control, name: 'contrato_vigencia_id' })
  const elegido = contratos.find((c) => c.id === elegidoId)

  if (!cargando && contratos.length === 0) {
    return (
      <Alert color={SEMANTIC_COLOR.warning} icon={<IconAlertTriangle size={18} />} title="No hay contratos vigentes">
        Regístrelos en Configuración → Contratos, con su administrador, para escalar al proveedor.
      </Alert>
    )
  }

  return (
    <Stack gap="md">
      <Controller name="contrato_vigencia_id" control={control} render={({ field }) => (
        <Select label="Contrato" placeholder={cargando ? 'Cargando los contratos…' : 'Seleccionar'} withAsterisk={obligatorio('contrato_vigencia_id')}
          allowDeselect={false} {...contained} error={errors.contrato_vigencia_id?.message}
          data={contratos.map((c) => ({ value: String(c.id), label: `${c.proceso} · ${c.proveedor ?? 'Sin proveedor'}`, disabled: c.aviso_administrador !== null }))}
          renderOption={({ option }) => {
            const c = contratos.find((x) => String(x.id) === option.value)
            return (
              <Stack gap={0}>
                <Text size="sm">{option.label}</Text>
                {c && <Text size="xs" c="dimmed">{c.cubre_el_equipo ? 'El del equipo · ' : ''}{detalleDe(c)}</Text>}
                {c?.aviso_administrador && <Text size="xs" c={SEMANTIC_COLOR.warning}>{c.aviso_administrador}</Text>}
              </Stack>
            )
          }}
          value={field.value ? String(field.value) : null} onChange={(v) => field.onChange(v ? Number(v) : undefined)} />
      )} />
      {elegido && <Text size="xs" c="dimmed" mt={-8}>{detalleDe(elegido)}</Text>}
      {elegido && ticket.bien && !elegido.cubre_el_equipo && (
        <Alert color={SEMANTIC_COLOR.warning} icon={<IconAlertTriangle size={18} />}>
          El equipo {ticket.bien.codigo_institucional} no figura en ese contrato. Puede seguir si es un contrato de servicio que lo cubre.
        </Alert>
      )}

      {!ticket.bien && (
        <Controller name="bien_informatico_id" control={control} render={({ field }) => (
          <BuscarEquipoSelect label="Equipo que atenderá el proveedor" required={obligatorio('bien_informatico_id')}
            value={field.value} onChange={(id) => field.onChange(id ?? null)} error={errors.bien_informatico_id?.message} />
        )} />
      )}

      <Textarea label="Diagnóstico de TIC" withAsterisk={obligatorio('diagnostico')} autosize minRows={3}
        placeholder="Qué se revisó y qué se encontró. Va en el requerimiento para el proveedor."
        error={errors.diagnostico?.message} {...contained} {...register('diagnostico')} />

      <Text size="sm" c="dimmed">
        Se avisa por correo al administrador del contrato, que lo recibe y lo gestiona. El ticket sigue a nombre de
        quien lo atiende, y el plazo de TIC se detiene mientras está con el proveedor.
      </Text>
    </Stack>
  )
}
