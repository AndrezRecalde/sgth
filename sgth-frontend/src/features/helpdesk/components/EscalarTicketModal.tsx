'use client'

import { useState } from 'react'
import { SegmentedControl, Select, Stack, Text, Textarea } from '@mantine/core'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useEscalarAlProveedor } from '../hooks/useEscalarAlProveedor'
import { useProveedorMutations } from '../hooks/useProveedorTicket'
import { useCatalogosHelpdesk } from '../hooks/useTickets'
import { useTicketTicMutations } from '../hooks/useTicketsTic'
import type { EscalarProveedorFormData } from '../schemas/proveedor.schema'
import { escalarSchema, type EscalarFormData } from '../schemas/tramite.schema'
import type { Ticket } from '../services/tipos'
import { tecnicosPorSubunidad } from '../utils/tecnicos'
import { EscalarAlProveedorCampos } from './EscalarAlProveedorCampos'

/**
 * Escalar a especialista (nivel 2) o al proveedor (nivel 3). Al especialista,
 * quien reparte puede pasarlo a otro técnico; el técnico lo devuelve al
 * coordinador, que decide quién sigue (2026-11-06). Al proveedor va con un
 * contrato vigente y el diagnóstico de TIC, y lo recibe el administrador del
 * contrato (2026-12-19, §4.2). Un pedido de consumibles no va al proveedor.
 */
export function EscalarTicketModal({ ticket, onClose }: { ticket: Ticket; onClose: () => void }) {
  const contained = useContainedInput()
  const { hasPermiso } = useAuth()
  const reparte = hasPermiso('asignar-ticket')
  const deConsumibles = Boolean(ticket.categoria?.es_consumibles)
  // Ya en el nivel 2 (o en el 3, de vuelta del proveedor), solo queda el proveedor.
  const [nivel, setNivel] = useState<2 | 3>(ticket.nivel >= 2 && !deConsumibles ? 3 : 2)
  const { escalar } = useTicketTicMutations()
  const { escalar: alProveedor } = useProveedorMutations()
  const { data: catalogos } = useCatalogosHelpdesk()
  const especialista = useForm<EscalarFormData>({
    resolver: zodResolver(escalarSchema),
    defaultValues: { nivel: 2, motivo: '', tecnico_id: null },
  })
  const proveedor = useEscalarAlProveedor(ticket, !deConsumibles)
  const { errors } = especialista.formState

  const aEspecialista = (v: EscalarFormData) =>
    escalar.mutateAsync({ id: ticket.id, nivel: 2, motivo: v.motivo, tecnicoId: v.tecnico_id }).then(onClose)
      .catch((e) => erroresAlFormulario(e, especialista.setError, ['nivel', 'motivo', 'tecnico_id'], 'No se pudo escalar el ticket'))
  const aProveedor = (v: EscalarProveedorFormData) => {
    // El esquema no deja pasar un contrato vacío: esto solo se lo dice al tipo.
    if (v.contrato_vigencia_id === null) return
    return alProveedor.mutateAsync({ id: ticket.id, data: {
      contrato_vigencia_id: v.contrato_vigencia_id, diagnostico: v.diagnostico, bien_informatico_id: v.con_equipo ? null : v.bien_informatico_id,
    } }).then(onClose)
      .catch((e) => erroresAlFormulario(e, proveedor.form.setError, ['contrato_vigencia_id', 'diagnostico', 'bien_informatico_id'], 'No se pudo escalar el ticket al proveedor'))
  }

  return (
    <FormModal opened onClose={onClose} title={`Escalar ${ticket.folio}`}
      onSubmit={nivel === 3 ? proveedor.form.handleSubmit(aProveedor) : especialista.handleSubmit(aEspecialista)}
      submitLabel={nivel === 3 ? 'Escalar al proveedor' : 'Escalar'} submitting={escalar.isPending || alProveedor.isPending}
      submitDisabled={nivel === 3 && !proveedor.cargando && !proveedor.contratos.some((c) => c.vigente)} size={nivel === 3 ? 'lg' : 'md'}>
      <Stack gap="md">
        <Stack gap={4}>
          <Text size="sm" fw={500}>Nivel</Text>
          <SegmentedControl value={String(nivel)} onChange={(v) => setNivel(v === '3' ? 3 : 2)}
            data={[
              { value: '2', label: '2 · Especialista', disabled: ticket.nivel >= 2 },
              { value: '3', label: '3 · Proveedor', disabled: deConsumibles },
            ]} />
          {deConsumibles && <Text size="xs" c="dimmed">Un pedido de consumibles no se escala al proveedor: lo entrega Bodega o TIC.</Text>}
        </Stack>

        {nivel === 3 ? (
          <EscalarAlProveedorCampos ticket={ticket} form={proveedor.form} contratos={proveedor.contratos} delEquipo={proveedor.delEquipo}
            hayEquipo={proveedor.hayEquipo} cargando={proveedor.cargando} elegirEquipo={proveedor.elegirEquipo} />
        ) : (
          <>
            <Textarea label="Por qué" withAsterisk autosize minRows={2} placeholder="Ej.: Parece falla del switch del piso; requiere a Infraestructura."
              error={errors.motivo?.message} {...contained} {...especialista.register('motivo')} />
            {reparte ? (
              <Controller name="tecnico_id" control={especialista.control} render={({ field }) => (
                <Select label="A quién" placeholder="De vuelta a la cola" clearable searchable {...contained} error={errors.tecnico_id?.message}
                  data={tecnicosPorSubunidad(catalogos, ticket.unidad_tic?.id ?? null)}
                  value={field.value ? String(field.value) : null} onChange={(v) => field.onChange(v ? Number(v) : null)} />
              )} />
            ) : (
              <Text size="sm" c="dimmed">El ticket vuelve al coordinador de la mesa de ayuda, que decide quién sigue.</Text>
            )}
          </>
        )}
      </Stack>
    </FormModal>
  )
}
