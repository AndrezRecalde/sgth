'use client'

import { Checkbox, Group, Radio, Select, Stack, Switch, Text, Textarea } from '@mantine/core'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { BuscarEquipoSelect } from '@/features/inventario-ti/components/BuscarEquipoSelect'
import { MOTIVOS_BAJA } from '@/features/inventario-ti/constants/bajas'
import { useTicketTicMutations } from '../hooks/useTicketsTic'
import { resolverSchema, type ResolverFormData } from '../schemas/tramite.schema'
import type { Ticket } from '../services/tipos'
import { TIPOS_MANTENIMIENTO } from './MantenimientoDelTicket'

const ESTADOS_EQUIPO: { value: 'disponible' | 'en_mantenimiento' | 'en_garantia'; label: string }[] = [
  { value: 'disponible', label: 'Vuelve al servicio' },
  { value: 'en_mantenimiento', label: 'Sigue en mantenimiento' },
  { value: 'en_garantia', label: 'Queda con el proveedor' },
]

const CAMPOS = [
  'solucion', 'tipo_mantenimiento', 'estado_equipo', 'bien_informatico_id', 'motivo_sin_equipo',
  'proponer_baja', 'baja_motivo', 'baja_diagnostico', 'baja_recomendacion',
]

/**
 * Resolver con la solución escrita: es lo que lee el usuario al confirmar. Si
 * el ticket tiene equipo, queda el mantenimiento en su ficha: correctivo,
 * preventivo si el pedido era una limpieza (2026-12-12) o repotenciación
 * (2026-12-18). El que se pidió con «Es un mantenimiento» arranca en el tipo
 * previsto y lo deja aunque la categoría no sea de hardware: todo
 * mantenimiento sale de un ticket. Uno de hardware sin equipo pide el que se
 * atendió o por qué no es del inventario (2026-11-05): así nadie elige
 * cualquiera para poder cerrar.
 *
 * Si el equipo no tiene arreglo (2026-12-16), aquí mismo se propone su baja,
 * ligada al ticket, con lo que pide la ficha: motivo, diagnóstico técnico y
 * recomendación. Espera al jefe de TIC. La solución y el diagnóstico son para
 * lectores distintos —el usuario y el informe que se firma—, así que el
 * diagnóstico no se copia de la solución: copiado, quedaba igual.
 */
export function ResolverTicketModal({ ticket, onClose }: { ticket: Ticket; onClose: () => void }) {
  const contained = useContainedInput()
  const { hasPermiso } = useAuth()
  const { resolver } = useTicketTicMutations()
  const deHardware = Boolean(ticket.categoria?.es_hardware && !ticket.categoria?.es_consumibles)
  const pideEquipo = deHardware && !ticket.bien
  // Lo que encargó el Jefe de TIC (2026-12-14): se cierra al resolverla.
  const actividad = ticket.es_actividad_relevante

  const { register, control, handleSubmit, setError, formState: { errors } } = useForm<ResolverFormData>({
    resolver: zodResolver(resolverSchema),
    defaultValues: {
      solucion: '', registrar_mantenimiento: Boolean(ticket.bien && (ticket.categoria?.es_hardware || ticket.tipo_mantenimiento)),
      tipo_mantenimiento: ticket.tipo_mantenimiento ?? 'correctivo',
      estado_equipo: null, pide_equipo: pideEquipo, bien_informatico_id: null, sin_equipo: false, motivo_sin_equipo: '',
      proponer_baja: false, baja_motivo: 'dano_irreparable', baja_diagnostico: '', baja_recomendacion: '',
    },
  })
  const mantenimiento = useWatch({ control, name: 'registrar_mantenimiento' })
  const sinEquipo = useWatch({ control, name: 'sin_equipo' })
  const equipoElegido = useWatch({ control, name: 'bien_informatico_id' })
  // El interruptor del mantenimiento: con el equipo que ya tenía, o con el que se elige aquí.
  const conEquipo = Boolean(ticket.bien) || (pideEquipo && !sinEquipo && Boolean(equipoElegido))
  // Proponer la baja es trabajo de inventario, como desde la ficha del equipo.
  const puedeProponerBaja = conEquipo && (hasPermiso('operar-inventario-ti') || hasPermiso('gestionar-inventario-ti'))
  const proponerBaja = useWatch({ control, name: 'proponer_baja' }) && puedeProponerBaja
  // Con la baja, al usuario se le dice qué pasa con su equipo; lo técnico va en el diagnóstico.
  const ayudaSolucion = actividad ? 'Va en su informe de Actividades de soporte.'
    : proponerBaja ? 'La lee el usuario: dígale qué pasa con su equipo. El detalle técnico va en el diagnóstico.'
      : ticket.cierra_al_resolver ? 'Queda en el ticket y en el historial del equipo: no tiene custodio que la confirme.'
        : 'La lee el usuario al confirmar: escríbala para él.'
  const ejemploSolucion = actividad ? 'Ej.: Quedó el respaldo de los buzones en el almacenamiento de red.'
    : proponerBaja ? 'Ej.: Su impresora no tiene reparación; se propuso su baja al jefe de TIC.'
      : 'Ej.: Se reemplazó el cable de red del puesto y se probó la navegación.'

  const enviar = (v: ResolverFormData) =>
    resolver.mutateAsync({
      id: ticket.id,
      data: {
        solucion: v.solucion,
        // Con el equipo elegido aquí, el de hardware deja su mantenimiento (lo decide el backend).
        registrar_mantenimiento: ticket.bien ? v.registrar_mantenimiento : true,
        tipo_mantenimiento: v.tipo_mantenimiento,
        estado_equipo: conEquipo && (ticket.bien ? v.registrar_mantenimiento : true) ? v.estado_equipo : null,
        bien_informatico_id: pideEquipo && !v.sin_equipo ? v.bien_informatico_id : null,
        motivo_sin_equipo: pideEquipo && v.sin_equipo ? v.motivo_sin_equipo : null,
        ...(proponerBaja ? {
          proponer_baja: true, baja_motivo: v.baja_motivo, baja_diagnostico: v.baja_diagnostico,
          baja_recomendacion: v.baja_recomendacion || null,
        } : {}),
      },
    }).then(onClose)
      .catch((e) => erroresAlFormulario(e, setError, CAMPOS, 'No se pudo resolver el ticket'))

  const estadoEquipo = (
    <>
      <Controller name="tipo_mantenimiento" control={control} render={({ field }) => (
        <Radio.Group label="Tipo de mantenimiento" error={errors.tipo_mantenimiento?.message}
          value={field.value} onChange={(v) => field.onChange(TIPOS_MANTENIMIENTO.find((m) => m.value === v)?.value ?? field.value)}>
          <Group gap="md" mt={4}>
            {TIPOS_MANTENIMIENTO.map((m) => <Radio key={m.value} value={m.value} label={m.label} />)}
          </Group>
        </Radio.Group>
      )} />
      {/* Botones de opción y no una lista: la lista se abría hacia arriba,
          sobre el interruptor, y el clic que elegía la opción lo apagaba. */}
      <Controller name="estado_equipo" control={control} render={({ field }) => (
        <Radio.Group label="El equipo queda" error={errors.estado_equipo?.message}
          value={field.value ?? 'sin_cambios'}
          onChange={(v) => field.onChange(ESTADOS_EQUIPO.find((e) => e.value === v)?.value ?? null)}>
          <Group gap="md" mt={4}>
            <Radio value="sin_cambios" label="Sin cambios" />
            {ESTADOS_EQUIPO.map((e) => <Radio key={e.value} value={e.value} label={e.label} />)}
          </Group>
        </Radio.Group>
      )} />
    </>
  )

  return (
    <FormModal opened onClose={onClose} title={`Resolver ${ticket.folio}`} onSubmit={handleSubmit(enviar)}
      submitLabel="Resolver" submitting={resolver.isPending} size="lg">
      <Stack gap="md">
        <Textarea label={actividad ? '¿Qué hizo?' : 'Solución'} withAsterisk autosize minRows={3}
          description={ayudaSolucion} placeholder={ejemploSolucion}
          error={errors.solucion?.message} {...contained}
          {...register('solucion')} />

        {pideEquipo && (
          <Stack gap="xs">
            {!sinEquipo && (
              <Controller name="bien_informatico_id" control={control} render={({ field }) => (
                <BuscarEquipoSelect label="Equipo atendido" required soloPrincipales={false} placeholder="Código, serie o modelo"
                  value={field.value} onChange={(id) => field.onChange(id ?? null)} error={errors.bien_informatico_id?.message} />
              )} />
            )}
            <Controller name="sin_equipo" control={control} render={({ field }) => (
              <Checkbox label="No es un equipo del inventario"
                description="Una laptop personal, un periférico sin código, un equipo de otra entidad. No deja mantenimiento."
                checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
            )} />
            {sinEquipo && (
              <Textarea label="¿Por qué?" placeholder="Ej.: laptop personal del servidor" withAsterisk autosize minRows={2}
                error={errors.motivo_sin_equipo?.message} {...contained} {...register('motivo_sin_equipo')} />
            )}
            {conEquipo && estadoEquipo}
          </Stack>
        )}

        {ticket.bien && (
          <>
            <Controller name="registrar_mantenimiento" control={control} render={({ field }) => (
              <Switch label={`Registrar el mantenimiento en ${ticket.bien?.codigo_institucional}`}
                checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
            )} />
            {mantenimiento && estadoEquipo}
          </>
        )}

        {puedeProponerBaja && (
          <Stack gap="xs">
            <Controller name="proponer_baja" control={control} render={({ field }) => (
              <Switch label="Proponer la baja de este equipo"
                description="Si no tiene arreglo. Sigue en servicio hasta que el jefe de TIC apruebe la baja."
                checked={field.value} onChange={(e) => field.onChange(e.currentTarget.checked)} />
            )} />
            {proponerBaja && (
              <>
                <Controller name="baja_motivo" control={control} render={({ field }) => (
                  <Select label="Motivo de la baja" data={MOTIVOS_BAJA} allowDeselect={false} withAsterisk
                    error={errors.baja_motivo?.message} {...contained}
                    value={field.value} onChange={(v) => v && field.onChange(v)} />
                )} />
                <Textarea label="Diagnóstico técnico" withAsterisk autosize minRows={3}
                  description="Va en el informe técnico de baja, que se firma: la causa y lo que se probó."
                  placeholder="Ej.: El motor de arrastre está quemado y el repuesto ya no se fabrica. Se probó con otro cable y otra toma."
                  error={errors.baja_diagnostico?.message} {...contained} {...register('baja_diagnostico')} />
                <Textarea label="Recomendación" autosize minRows={2} placeholder="Ej.: Dar de baja y reponer el equipo."
                  error={errors.baja_recomendacion?.message} {...contained} {...register('baja_recomendacion')} />
              </>
            )}
          </Stack>
        )}
        <Text size="xs" c="dimmed">
          {actividad ? 'Una actividad relevante se cierra al resolverla: no espera confirmación.'
            : ticket.cierra_al_resolver ? 'El equipo no tiene custodio que confirme: el ticket se cierra al resolverlo.'
              : 'Si el usuario no confirma ni reabre, el ticket se cierra solo a los 3 días hábiles.'}
        </Text>
      </Stack>
    </FormModal>
  )
}
