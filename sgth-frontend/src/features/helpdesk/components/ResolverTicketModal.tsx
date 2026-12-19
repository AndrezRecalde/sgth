'use client'

import { Checkbox, Group, Radio, Stack, Text, Textarea } from '@mantine/core'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { BuscarEquipoSelect } from '@/features/inventario-ti/components/BuscarEquipoSelect'
import { dejaMantenimiento } from '../constants/soporte'
import { useTicketTicMutations } from '../hooks/useTicketsTic'
import { resolverSchema, type ResolverFormData } from '../schemas/tramite.schema'
import type { Ticket } from '../services/tipos'
import { ProponerBajaAlResolver } from './ProponerBajaAlResolver'
import { TipoSoporteRadio } from './TipoSoporteRadio'

const ESTADOS_EQUIPO: { value: 'disponible' | 'en_mantenimiento' | 'en_garantia'; label: string }[] = [
  { value: 'disponible', label: 'Vuelve al servicio' },
  { value: 'en_mantenimiento', label: 'Sigue en mantenimiento' },
  { value: 'en_garantia', label: 'Queda con el proveedor' },
]

const CAMPOS = [
  'solucion', 'tipo_soporte', 'estado_equipo', 'bien_informatico_id', 'motivo_sin_equipo',
  'proponer_baja', 'baja_motivo', 'baja_diagnostico', 'baja_recomendacion',
]

/**
 * Resolver con la solución escrita, que es lo que lee el usuario al confirmar,
 * y el tipo de soporte (2026-12-19): qué hizo TIC, lo dice el técnico, que es
 * quien vio el equipo. Es obligatorio y no viene marcado; la categoría sugiere
 * uno. Los de mantenimiento piden el equipo atendido, en cualquier categoría,
 * y lo dejan en su ficha. Reemplazan el interruptor «Registrar el
 * mantenimiento», que venía encendido y convertía «reconecté el mouse» en un
 * correctivo si nadie lo apagaba.
 *
 * Uno de hardware que no es mantenimiento pide el equipo o por qué no es del
 * inventario (2026-11-05): así nadie elige cualquiera para poder cerrar.
 *
 * Si el equipo no tiene arreglo (2026-12-16), aquí mismo se propone su baja
 * (ProponerBajaAlResolver). La solución y el diagnóstico son para lectores
 * distintos —el usuario y el informe que se firma—, así que no se copian.
 */
export function ResolverTicketModal({ ticket, onClose }: { ticket: Ticket; onClose: () => void }) {
  const contained = useContainedInput()
  const { hasPermiso } = useAuth()
  const { resolver } = useTicketTicMutations()
  const deConsumibles = Boolean(ticket.categoria?.es_consumibles)
  const deHardware = Boolean(ticket.categoria?.es_hardware && !deConsumibles)
  // Lo que encargó el Jefe de TIC (2026-12-14): se cierra al resolverla.
  const actividad = ticket.es_actividad_relevante
  const sugerido = ticket.categoria?.tipo_soporte_sugerido ?? (deConsumibles ? 'entrega_consumibles' : null)

  const { register, control, handleSubmit, setError, formState: { errors } } = useForm<ResolverFormData>({
    resolver: zodResolver(resolverSchema),
    defaultValues: {
      solucion: '', tipo_soporte: null, estado_equipo: null, con_equipo: Boolean(ticket.bien), de_hardware: deHardware,
      bien_informatico_id: null, sin_equipo: false, motivo_sin_equipo: '',
      proponer_baja: false, baja_motivo: 'dano_irreparable', baja_diagnostico: '', baja_recomendacion: '',
    },
  })
  const tipo = useWatch({ control, name: 'tipo_soporte' })
  const mantenimiento = dejaMantenimiento(tipo)
  const sinEquipo = useWatch({ control, name: 'sin_equipo' })
  const equipoElegido = useWatch({ control, name: 'bien_informatico_id' })
  // El equipo se pide si el ticket no lo trae y es un mantenimiento, o es de hardware.
  const pideEquipo = !ticket.bien && (mantenimiento || deHardware)
  // «No es del inventario» solo si no es un mantenimiento: ese queda en una ficha.
  const puedeSinEquipo = pideEquipo && !mantenimiento
  const sinDelInventario = puedeSinEquipo && sinEquipo
  const conEquipo = Boolean(ticket.bien) || (pideEquipo && !sinDelInventario && Boolean(equipoElegido))
  // Proponer la baja es trabajo de inventario, como desde la ficha del equipo.
  const puedeProponerBaja = conEquipo && (hasPermiso('operar-inventario-ti') || hasPermiso('gestionar-inventario-ti'))
  const proponerBaja = useWatch({ control, name: 'proponer_baja' }) && puedeProponerBaja
  // Con la baja, al usuario se le dice qué pasa con su equipo; lo técnico va en el diagnóstico.
  const ayudaSolucion = actividad ? 'Va en su informe de Actividades de soporte.'
    : proponerBaja ? 'La lee el usuario: dígale qué pasa con su equipo. El detalle técnico va en el diagnóstico.'
      : 'La lee el usuario al confirmar: escríbala para él.'
  const ejemploSolucion = actividad ? 'Ej.: Quedó el respaldo de los buzones en el almacenamiento de red.'
    : proponerBaja ? 'Ej.: Su impresora no tiene reparación; se propuso su baja al jefe de TIC.'
      : 'Ej.: Se reemplazó el cable de red del puesto y se probó la navegación.'

  const enviar = (v: ResolverFormData) => v.tipo_soporte && resolver.mutateAsync({
    id: ticket.id,
    data: {
      solucion: v.solucion,
      tipo_soporte: v.tipo_soporte,
      estado_equipo: mantenimiento && conEquipo ? v.estado_equipo : null,
      bien_informatico_id: pideEquipo && !sinDelInventario ? v.bien_informatico_id : null,
      motivo_sin_equipo: sinDelInventario ? v.motivo_sin_equipo : null,
      ...(proponerBaja ? {
        proponer_baja: true, baja_motivo: v.baja_motivo, baja_diagnostico: v.baja_diagnostico,
        baja_recomendacion: v.baja_recomendacion || null,
      } : {}),
    },
  }).then(onClose)
    .catch((e) => erroresAlFormulario(e, setError, CAMPOS, 'No se pudo resolver el ticket'))

  return (
    <FormModal opened onClose={onClose} title={`Resolver ${ticket.folio}`} onSubmit={handleSubmit(enviar)}
      submitLabel="Resolver" submitting={resolver.isPending} size="lg">
      <Stack gap="md">
        <Textarea label={actividad ? '¿Qué hizo?' : 'Solución'} withAsterisk autosize minRows={3}
          description={ayudaSolucion} placeholder={ejemploSolucion}
          error={errors.solucion?.message} {...contained}
          {...register('solucion')} />

        <Controller name="tipo_soporte" control={control} render={({ field }) => (
          <TipoSoporteRadio value={field.value} onChange={field.onChange} error={errors.tipo_soporte?.message}
            sugerido={sugerido} deConsumibles={deConsumibles} />
        )} />

        {pideEquipo && (
          <Stack gap="xs">
            {!sinDelInventario && (
              <Controller name="bien_informatico_id" control={control} render={({ field }) => (
                <BuscarEquipoSelect label="Equipo atendido" required soloPrincipales={false} placeholder="Código, serie o modelo"
                  value={field.value} onChange={(id) => field.onChange(id ?? null)} error={errors.bien_informatico_id?.message} />
              )} />
            )}
            {puedeSinEquipo && (
              <Controller name="sin_equipo" control={control} render={({ field }) => (
                <Checkbox label="No es un equipo del inventario"
                  description="Una laptop personal, un periférico sin código, un equipo de otra entidad."
                  checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
              )} />
            )}
            {sinDelInventario && (
              <Textarea label="¿Por qué?" placeholder="Ej.: laptop personal del servidor" withAsterisk autosize minRows={2}
                error={errors.motivo_sin_equipo?.message} {...contained} {...register('motivo_sin_equipo')} />
            )}
          </Stack>
        )}

        {/* Botones de opción y no una lista: la lista se abría hacia arriba y
            el clic que elegía la opción caía en el campo de abajo. */}
        {mantenimiento && conEquipo && (
          <Controller name="estado_equipo" control={control} render={({ field }) => (
            <Radio.Group label={ticket.bien ? `El equipo ${ticket.bien.codigo_institucional} queda` : 'El equipo queda'} error={errors.estado_equipo?.message}
              value={field.value ?? 'sin_cambios'}
              onChange={(v) => field.onChange(ESTADOS_EQUIPO.find((e) => e.value === v)?.value ?? null)}>
              <Group gap="md" mt={4}>
                <Radio value="sin_cambios" label="Sin cambios" />
                {ESTADOS_EQUIPO.map((e) => <Radio key={e.value} value={e.value} label={e.label} />)}
              </Group>
            </Radio.Group>
          )} />
        )}

        {puedeProponerBaja && <ProponerBajaAlResolver control={control} register={register} errors={errors} abierta={proponerBaja} />}
        <Text size="xs" c="dimmed">
          {actividad
            ? 'Una actividad relevante se cierra al resolverla: no espera confirmación.'
            : 'Si el usuario no confirma ni reabre, el ticket se cierra solo a los 3 días hábiles.'}
        </Text>
      </Stack>
    </FormModal>
  )
}
