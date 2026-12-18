'use client'

import { useState } from 'react'
import { Grid, Select, Switch, TextInput, Textarea } from '@mantine/core'
import { Controller, useForm, useWatch, type DefaultValues } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useAuth } from '@/hooks/useAuth'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { BuscarServidorSelect } from '@/features/expediente/components/BuscarServidorSelect'
import { useCatalogosHelpdesk } from '../hooks/useTickets'
import { useTicketTicMutations } from '../hooks/useTicketsTic'
import { registroTicketSchema, type RegistroTicketFormData } from '../schemas/ticket.schema'
import type { Ticket } from '../services/tipos'
import { tecnicosPorSubunidad } from '../utils/tecnicos'
import { AsignarAlRegistrar } from './AsignarAlRegistrar'
import {
  EquipoDelTicket, MantenimientoDelTicket, solicitanteDelMantenimiento, type EquipoElegido, type EquipoParaMantenimiento,
} from './MantenimientoDelTicket'

const CAMPOS = [
  'prioridad', 'problema_frecuente_id', 'comentario', 'categoria_id', 'asunto', 'descripcion', 'bien_informatico_id', 'tecnico_id', 'tipo_mantenimiento',
] as const
const SIN_SOLICITANTE = 'El equipo no tiene custodio y TIC no tiene jefe registrado: no hay a nombre de quién pedirlo'

const VALORES: DefaultValues<RegistroTicketFormData> = {
  con_problema: false, problema_frecuente_id: null, asignar: false, tecnico_id: null, es_mantenimiento: false, tipo_mantenimiento: 'correctivo',
  asunto: '', descripcion: '', comentario: '', bien_informatico_id: null, archivo: null, prioridad: 'media',
}

interface Props {
  opened: boolean
  onClose: () => void
  onCreado: (t: Ticket) => void
  /** «Pedir un mantenimiento» (2026-12-18): abre con el interruptor puesto, y con el equipo si viene de su ficha. */
  mantenimiento?: { equipo?: EquipoParaMantenimiento }
}

/**
 * TIC registra el ticket de quien llamó o vino al mostrador. Con un problema
 * frecuente, lo demás sale de él y la prioridad propuesta es la suya; sin él,
 * se escribe como siempre. Puede vincular cualquier equipo del inventario,
 * no solo los del servidor.
 *
 * Qué forma se llena lo decide el interruptor «Es un problema frecuente»
 * (2026-12-14): encendido, solo el problema y lo que contó; apagado, la
 * categoría, el asunto y la descripción. Antes era una lista cuya opción
 * vacía, «Otro problema», escondía o mostraba los campos al elegir.
 *
 * Quien reparte puede, con «Asignarlo ahora», dejarlo ya con un técnico: los
 * del área de la categoría van primero, con lo que tiene cada uno en curso.
 *
 * Con «Es un mantenimiento» (2026-12-18) el equipo va primero y quién lo pide
 * sale de él (MantenimientoDelTicket): el técnico no registra tickets.
 */
export function RegistrarTicketModal({ opened, ...props }: Props) {
  return opened ? <Formulario {...props} /> : null
}

function Formulario({ onClose, onCreado, mantenimiento }: Omit<Props, 'opened'>) {
  const contained = useContainedInput()
  const { hasPermiso } = useAuth()
  const reparte = hasPermiso('asignar-ticket')
  const { registrar } = useTicketTicMutations()
  const { data: catalogos } = useCatalogosHelpdesk()
  const problemas = catalogos?.problemas ?? []
  const inicial = mantenimiento?.equipo
  const { register, control, handleSubmit, setError, setValue, clearErrors, formState: { errors } } = useForm<RegistroTicketFormData>({
    resolver: zodResolver(registroTicketSchema),
    defaultValues: { ...VALORES, es_mantenimiento: Boolean(mantenimiento), bien_informatico_id: inicial?.id ?? null },
  })
  // El equipo elegido, con su texto y su custodio: los dos campos de equipo lo comparten.
  const [elegido, setElegido] = useState<EquipoElegido | undefined>(inicial ? { texto: inicial.texto, custodio: inicial.custodio } : undefined)
  const esMantenimiento = useWatch({ control, name: 'es_mantenimiento' })
  const conProblema = useWatch({ control, name: 'con_problema' })
  const problemaId = useWatch({ control, name: 'problema_frecuente_id' })
  const problema = conProblema ? problemas.find((p) => p.id === problemaId) : undefined
  const categoriaId = useWatch({ control, name: 'categoria_id' })
  // El área del ticket ordena la lista: la de la categoría, o la del problema.
  const area = catalogos?.categorias.find((c) => c.id === (conProblema ? problema?.categoria_id : categoriaId))?.unidad_tic_id ?? null

  const enviar = (v: RegistroTicketFormData) => {
    const solicitante = v.es_mantenimiento ? solicitanteDelMantenimiento(elegido?.custodio, catalogos?.jefe_tic) : v.servidor_id
    if (!solicitante) return setError('bien_informatico_id', { type: 'manual', message: SIN_SOLICITANTE })
    const comunes = {
      servidor_id: solicitante, prioridad: v.prioridad, bien_informatico_id: v.bien_informatico_id, archivo: v.archivo,
      ...(reparte && v.asignar && v.tecnico_id ? { tecnico_id: v.tecnico_id } : {}),
      ...(v.es_mantenimiento ? { tipo_mantenimiento: v.tipo_mantenimiento } : {}),
    }
    const datos = v.con_problema && v.problema_frecuente_id
      ? { ...comunes, problema_frecuente_id: v.problema_frecuente_id, comentario: v.comentario || null }
      : { ...comunes, categoria_id: v.categoria_id, asunto: v.asunto, descripcion: v.descripcion }

    return registrar.mutateAsync(datos).then((t) => { onClose(); onCreado(t) })
      .catch((e) => erroresAlFormulario(e, setError, v.es_mantenimiento ? CAMPOS : [...CAMPOS, 'servidor_id'], 'No se pudo registrar el ticket'))
  }

  const equipo = { control, texto: elegido?.texto, error: errors.bien_informatico_id?.message, onElegido: setElegido }

  return (
    <FormModal opened onClose={onClose} title="Registrar un ticket" onSubmit={handleSubmit(enviar)}
      submitLabel="Registrar" submitting={registrar.isPending} size="lg">
      <Grid>
        <Grid.Col span={12}>
          <Controller name="es_mantenimiento" control={control} render={({ field }) => (
            <Switch label="Es un mantenimiento" description="Preventivo, correctivo o repotenciación de un equipo: lo pide su custodio"
              checked={field.value} onChange={(e) => { field.onChange(e.currentTarget.checked); clearErrors(['servidor_id', 'bien_informatico_id']) }} />
          )} />
        </Grid.Col>
        <Grid.Col span={{ base: 12, sm: 8 }}>
          {esMantenimiento ? <EquipoDelTicket {...equipo} obligatorio /> : (
            <Controller name="servidor_id" control={control} render={({ field }) => (
              <BuscarServidorSelect label="Quién pide la ayuda" required value={field.value ?? null}
                onChange={(id) => field.onChange(id ?? undefined)} error={errors.servidor_id?.message} />
            )} />
          )}
        </Grid.Col>
        <Grid.Col span={{ base: 12, sm: 4 }}>
          <Controller name="prioridad" control={control} render={({ field }) => (
            <Select label="Prioridad" placeholder="Elija la prioridad" allowDeselect={false} {...contained}
              data={(catalogos?.prioridades ?? []).map((p) => ({ value: p.valor, label: p.etiqueta }))}
              value={field.value} onChange={(v) => field.onChange(catalogos?.prioridades.find((p) => p.valor === v)?.valor ?? field.value)} />
          )} />
        </Grid.Col>
        {esMantenimiento && (
          <Grid.Col span={12}>
            <MantenimientoDelTicket control={control} custodio={elegido?.custodio} jefe={catalogos?.jefe_tic} />
          </Grid.Col>
        )}
        {problemas.length > 0 && (
          <Grid.Col span={12}>
            <Controller name="con_problema" control={control} render={({ field }) => (
              <Switch label="Es un problema frecuente" description="Lo demás sale del problema: solo se anota lo que contó"
                checked={field.value} onChange={(e) => {
                  const encendido = e.currentTarget.checked
                  field.onChange(encendido)
                  // Apagado, el problema elegido no viaja ni deja su error.
                  if (!encendido) setValue('problema_frecuente_id', null)
                  clearErrors(['problema_frecuente_id', 'categoria_id', 'asunto', 'descripcion'])
                }} />
            )} />
          </Grid.Col>
        )}
        {conProblema ? (
          <>
            <Grid.Col span={12}>
              <Controller name="problema_frecuente_id" control={control} render={({ field }) => (
                <Select label="Problema frecuente" placeholder="Elija el problema" withAsterisk searchable {...contained}
                  description={problema ? `${problema.categoria ?? ''}${problema.unidad_tic ? ` · ${problema.unidad_tic}` : ''}` : undefined}
                  error={errors.problema_frecuente_id?.message}
                  data={problemas.map((p) => ({ value: String(p.id), label: p.nombre }))}
                  value={field.value ? String(field.value) : null}
                  onChange={(v) => {
                    const elegido = problemas.find((p) => p.id === Number(v))
                    field.onChange(elegido?.id ?? null)
                    // La prioridad que TIC fijó en el problema; se puede cambiar.
                    if (elegido) setValue('prioridad', elegido.prioridad)
                  }} />
              )} />
            </Grid.Col>
            <Grid.Col span={12}>
              <Textarea label="Lo que contó" placeholder="Opcional. Va debajo de la descripción del problema." autosize minRows={2}
                description={problema?.descripcion} error={errors.comentario?.message} {...contained} {...register('comentario')} />
            </Grid.Col>
          </>
        ) : (
          <>
            <Grid.Col span={12}>
              <Controller name="categoria_id" control={control} render={({ field }) => (
                <Select label="Categoría" placeholder="Elija la categoría" withAsterisk searchable {...contained} error={errors.categoria_id?.message}
                  data={(catalogos?.categorias ?? []).map((c) => ({ value: String(c.id), label: c.nombre }))}
                  value={field.value ? String(field.value) : null} onChange={(v) => field.onChange(v ? Number(v) : undefined)} />
              )} />
            </Grid.Col>
            <Grid.Col span={12}>
              <TextInput label="Asunto" placeholder="Ej.: No tiene internet en su computador" withAsterisk
                error={errors.asunto?.message} {...contained} {...register('asunto')} />
            </Grid.Col>
            <Grid.Col span={12}>
              <Textarea label="¿Qué pasa?" placeholder="Lo que contó: desde cuándo, qué mensaje sale, qué ya intentó…" withAsterisk
                autosize minRows={3} error={errors.descripcion?.message} {...contained} {...register('descripcion')} />
            </Grid.Col>
          </>
        )}
        {!esMantenimiento && <Grid.Col span={12}><EquipoDelTicket {...equipo} obligatorio={false} /></Grid.Col>}
        {reparte && (
          <AsignarAlRegistrar control={control} setValue={setValue} clearErrors={clearErrors} error={errors.tecnico_id?.message}
            tecnicos={tecnicosPorSubunidad(catalogos, area)} />
        )}
      </Grid>
    </FormModal>
  )
}
