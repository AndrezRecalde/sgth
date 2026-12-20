'use client'

import { Alert, Select, Stack, Text, Textarea } from '@mantine/core'
import { IconAlertTriangle } from '@tabler/icons-react'
import { Controller, useWatch, type UseFormReturn } from 'react-hook-form'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { BuscarEquipoSelect } from '@/features/inventario-ti/components/BuscarEquipoSelect'
import { escalarProveedorSchema, type EscalarProveedorFormData } from '../schemas/proveedor.schema'
import type { Ticket } from '../services/tipos'
import type { ContratoParaEscalar } from '../services/tiposProveedor'
import { ContratoDelEquipo, vigenciaDe } from './ContratoDelEquipo'

interface Props {
  ticket: Ticket
  form: UseFormReturn<EscalarProveedorFormData>
  contratos: ContratoParaEscalar[]
  /** El contrato al que está ligado el equipo, aunque haya vencido. */
  delEquipo: ContratoParaEscalar | null
  /** Hay un equipo a la vista: el del ticket, o el que se eligió. */
  hayEquipo: boolean
  cargando: boolean
  /** El equipo que se eligió, para pedir su contrato. */
  elegirEquipo: (id: number | null) => void
}

/** Tipo, vigencia y quién lo administra: lo que decide a cuál se escala. */
const detalleDe = (c: ContratoParaEscalar) => [
  c.tipo_contrato_etiqueta ?? 'Sin tipo',
  vigenciaDe(c).toLowerCase(),
  c.administrador ? `administra ${c.administrador}` : null,
].filter(Boolean).join(' · ')

/**
 * El nivel 3 de «Escalar» (§4.2). Primero el equipo, si el ticket no lo
 * tiene; después su contrato de vigencia, con sus fechas y su administrador
 * (observación del 2026-12-20), que viene elegido si se puede escalar con él;
 * y el diagnóstico de TIC, que va en el requerimiento. Otro contrato vigente
 * se puede elegir —uno de servicio cubre equipos que no están ligados a él—,
 * con el aviso. Uno vencido, o cuyo administrador no recibiría el correo, no
 * se puede elegir.
 */
export function EscalarAlProveedorCampos({ ticket, form, contratos, delEquipo, hayEquipo, cargando, elegirEquipo }: Props) {
  const contained = useContainedInput()
  const { register, control, formState: { errors } } = form
  const { obligatorio } = useCamposObligatorios(escalarProveedorSchema, control)
  const elegidoId = useWatch({ control, name: 'contrato_vigencia_id' })
  const elegido = contratos.find((c) => c.id === elegidoId)
  const vigentes = contratos.filter((c) => c.vigente)

  return (
    <Stack gap="md">
      {!ticket.bien && (
        <Controller name="bien_informatico_id" control={control} render={({ field }) => (
          <BuscarEquipoSelect label="Equipo que atenderá el proveedor" required={obligatorio('bien_informatico_id')}
            value={field.value} error={errors.bien_informatico_id?.message}
            onChange={(id) => { field.onChange(id ?? null); elegirEquipo(id ?? null) }} />
        )} />
      )}

      {hayEquipo && !cargando && <ContratoDelEquipo contrato={delEquipo} />}

      {!cargando && vigentes.length === 0 ? (
        <Alert color={SEMANTIC_COLOR.warning} icon={<IconAlertTriangle size={18} />} title="No hay contratos vigentes">
          Regístrelos en Configuración → Contratos, con su administrador, para escalar al proveedor.
        </Alert>
      ) : (
        <Controller name="contrato_vigencia_id" control={control} render={({ field }) => (
          <Select label="Contrato con el que se escala" placeholder={cargando ? 'Cargando los contratos…' : 'Seleccionar'}
            withAsterisk={obligatorio('contrato_vigencia_id')} allowDeselect={false} {...contained} error={errors.contrato_vigencia_id?.message}
            data={contratos.map((c) => ({ value: String(c.id), label: `${c.proceso} · ${c.proveedor ?? 'Sin proveedor'}`, disabled: !c.vigente || c.aviso_administrador !== null }))}
            renderOption={({ option }) => {
              const c = contratos.find((x) => String(x.id) === option.value)
              const porQueNo = c && (!c.vigente ? 'Vencido: con él no se puede escalar.' : c.aviso_administrador)
              return (
                <Stack gap={0}>
                  <Text size="sm">{option.label}</Text>
                  {c && <Text size="xs" c="dimmed">{c.cubre_el_equipo ? 'El del equipo · ' : ''}{detalleDe(c)}</Text>}
                  {porQueNo && <Text size="xs" c={SEMANTIC_COLOR.warning}>{porQueNo}</Text>}
                </Stack>
              )
            }}
            value={field.value ? String(field.value) : null} onChange={(v) => field.onChange(v ? Number(v) : null)} />
        )} />
      )}
      {/* El del equipo ya lo detalla el bloque de arriba. */}
      {elegido && elegido.id !== delEquipo?.id && <Text size="xs" c="dimmed" mt={-8}>{detalleDe(elegido)}</Text>}
      {elegido && hayEquipo && !elegido.cubre_el_equipo && (
        <Alert color={SEMANTIC_COLOR.warning} icon={<IconAlertTriangle size={18} />}>
          El equipo{ticket.bien ? ` ${ticket.bien.codigo_institucional}` : ''} no figura en ese contrato. Puede seguir si es un contrato de servicio que lo cubre.
        </Alert>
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
