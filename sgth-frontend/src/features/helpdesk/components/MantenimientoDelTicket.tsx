'use client'

import { Group, Radio, Stack, Text } from '@mantine/core'
import { Controller, type Control } from 'react-hook-form'
import { BuscarEquipoSelect } from '@/features/inventario-ti/components/BuscarEquipoSelect'
import type { BienInformatico, TipoMantenimiento } from '@/features/inventario-ti/services/tipos'
import type { RegistroTicketFormData } from '../schemas/ticket.schema'

/** El custodio del equipo elegido, o null si está en la bodega de TIC. */
export type CustodioDelEquipo = { servidor_id: number; nombre: string } | null

/** El equipo ya elegido al abrir: «Pedir un mantenimiento» desde la ficha o desde Mantenimientos. */
export type EquipoParaMantenimiento = { id: number; texto: string; custodio: CustodioDelEquipo }

export const TIPOS_MANTENIMIENTO: { value: TipoMantenimiento; label: string }[] = [
  { value: 'preventivo', label: 'Preventivo (limpieza, revisión)' },
  { value: 'correctivo', label: 'Correctivo' },
  { value: 'repotenciacion', label: 'Repotenciación' },
]

export const custodioDe = (b: BienInformatico): CustodioDelEquipo =>
  b.custodio ? { servidor_id: b.custodio.servidor_id, nombre: b.custodio.nombre } : null

/** Quién pide el mantenimiento: el custodio, o el Jefe de TIC si el equipo no tiene. */
export const solicitanteDelMantenimiento = (custodio: CustodioDelEquipo | undefined, jefe: { servidor_id: number } | null | undefined) =>
  custodio === undefined ? undefined : custodio?.servidor_id ?? jefe?.servidor_id

interface Props {
  control: Control<RegistroTicketFormData>
  /** `undefined` mientras no se elige el equipo. */
  custodio: CustodioDelEquipo | undefined
  jefe: { nombre: string } | null | undefined
}

/**
 * «Es un mantenimiento» (2026-12-18): todo mantenimiento sale de un ticket.
 * El tipo previsto queda en el ticket y el técnico lo ve elegido al
 * resolverlo. Quién lo pide no se elige: es el custodio del equipo, que lo ve
 * en el Portal y confirma; si el equipo no tiene custodio, el Jefe de TIC, y
 * el ticket se cierra al resolverlo.
 */
export function MantenimientoDelTicket({ control, custodio, jefe }: Props) {
  const quien = custodio === undefined
    ? 'Lo pide el custodio del equipo: lo verá en el Portal y confirmará el trabajo.'
    : custodio
      ? `Lo pide su custodio, ${custodio.nombre}: lo verá en el Portal y confirmará el trabajo.`
      : jefe
        ? `El equipo no tiene custodio: lo pide el Jefe de TIC, ${jefe.nombre}, y se cierra al resolverlo.`
        : 'El equipo no tiene custodio y TIC no tiene jefe registrado en la estructura: no hay a nombre de quién pedirlo.'

  return (
    <Stack gap={6}>
      <Controller name="tipo_mantenimiento" control={control} render={({ field }) => (
        <Radio.Group label="Mantenimiento previsto" withAsterisk value={field.value}
          onChange={(v) => field.onChange(TIPOS_MANTENIMIENTO.find((t) => t.value === v)?.value ?? field.value)}>
          <Group gap="md" mt={4}>
            {TIPOS_MANTENIMIENTO.map((t) => <Radio key={t.value} value={t.value} label={t.label} />)}
          </Group>
        </Radio.Group>
      )} />
      <Text size="sm" c="dimmed">{quien}</Text>
    </Stack>
  )
}

/** El equipo elegido, con el texto con que se pinta y su custodio. */
export type EquipoElegido = { texto: string; custodio: CustodioDelEquipo }

interface EquipoProps {
  control: Control<RegistroTicketFormData>
  obligatorio: boolean
  texto?: string
  error?: string
  onElegido: (e: EquipoElegido | undefined) => void
}

/**
 * El equipo del ticket: arriba y obligatorio con «Es un mantenimiento», abajo
 * y opcional sin él. Los dos comparten el elegido, para no perder su texto ni
 * su custodio al cambiar el interruptor.
 */
export function EquipoDelTicket({ control, obligatorio, texto, error, onElegido }: EquipoProps) {
  return (
    <Controller name="bien_informatico_id" control={control} render={({ field }) => (
      <BuscarEquipoSelect label="Equipo" required={obligatorio} soloPrincipales={false} placeholder="Código, serie o modelo"
        value={field.value} textoInicial={texto} error={error}
        onChange={(id, t, bien) => {
          field.onChange(id)
          onElegido(id && bien ? { texto: t ?? '', custodio: custodioDe(bien) } : undefined)
        }} />
    )} />
  )
}
