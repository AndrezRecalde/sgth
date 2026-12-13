'use client'

import { Alert, Checkbox, Grid, Group, Stack, Textarea, TextInput } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { IconInfoCircle } from '@tabler/icons-react'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm } from 'react-hook-form'
import { FormModal, notificar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresDeCampo } from '@/lib/erroresDeCampo'
import { fromDateValue, hoyIso, sumarDias, toDateValue } from '@/lib/fecha'
import { REGIMEN_LABELS, type RegimenServidor } from '@/lib/regimen'
import { getApiErrorMessage, type CampanaDocumentos } from '@/types/api'
import { DIAS_SUGERIDOS_CAMPANA, esDocumentoIdentidad, OPCIONES_DOCUMENTO_IDENTIDAD } from '../constants/documentosIdentidad'
import { useGuardarCampana } from '../hooks/useCampanasDocumentos'
import { campanaDocumentosSchema, type CampanaDocumentosFormData } from '../schemas/campanaDocumentos.schema'
import { AlcanceCampanaCampos } from './AlcanceCampanaCampos'

interface Props {
  /** null para crear una nueva. */
  campana: CampanaDocumentos | null
  opened: boolean
  onClose: () => void
}

const CAMPOS = ['nombre', 'instrucciones', 'tipos_documento', 'abre_el', 'cierra_el'] as const

/** El cierre sugerido: la campaña dura 30 días contando el de apertura (D9). */
const cierreSugerido = (abreEl: string) => sumarDias(abreEl, DIAS_SUGERIDOS_CAMPANA - 1)

const esRegimen = (v: string): v is RegimenServidor => v in REGIMEN_LABELS

function valoresDe(c: CampanaDocumentos | null): CampanaDocumentosFormData {
  const abreEl = c?.abre_el ?? hoyIso()
  const unidades = c?.alcance.unidades.map((u) => u.id) ?? []
  const regimenes = c?.alcance.regimenes.map((r) => r.valor).filter(esRegimen) ?? []

  return {
    nombre:          c?.nombre ?? '',
    instrucciones:   c?.instrucciones ?? '',
    tipos_documento: c?.tipos_documento.map((d) => d.valor).filter(esDocumentoIdentidad) ?? ['cedula_identidad', 'papeleta_votacion'],
    alcance:         unidades.length || regimenes.length ? 'segmentado' : 'todos',
    unidades,
    regimenes,
    abre_el:         abreEl,
    cierra_el:       c?.cierra_el ?? cierreSugerido(abreEl),
  }
}

/**
 * Crear o cambiar una campaña de documentos (diseño, 7.2). Talento Humano
 * elige qué pide, a quién y cuándo (D9). Una abierta ya se le pidió a la
 * gente: solo cambian el nombre y las instrucciones.
 */
export function CampanaDocumentosModal({ campana, opened, onClose }: Props) {
  return opened ? <Formulario key={campana?.id ?? 'nueva'} campana={campana} onClose={onClose} /> : null
}

function Formulario({ campana, onClose }: { campana: CampanaDocumentos | null; onClose: () => void }) {
  const contained = useContainedInput()
  const guardar = useGuardarCampana(campana)
  const abierta = campana?.estado === 'abierta'

  const { control, register, handleSubmit, setError, setValue, getFieldState, formState: { errors } } =
    useForm<CampanaDocumentosFormData>({
      resolver: zodResolver(campanaDocumentosSchema),
      defaultValues: valoresDe(campana),
    })
  const { obligatorio, contexto } = useCamposObligatorios(campanaDocumentosSchema, control)

  const enviar = async (v: CampanaDocumentosFormData) => {
    const segmentado = v.alcance === 'segmentado'
    try {
      await guardar.mutateAsync({
        nombre:          v.nombre.trim(),
        instrucciones:   v.instrucciones.trim() || null,
        tipos_documento: v.tipos_documento,
        alcance:         { unidades: segmentado ? v.unidades : [], regimenes: segmentado ? v.regimenes : [] },
        abre_el:         v.abre_el,
        cierra_el:       v.cierra_el,
      })
      onClose()
    } catch (error) {
      const campos = erroresDeCampo(error)
      const enCampo = CAMPOS.filter((c) => campos?.[c])
      enCampo.forEach((c) => setError(c, { type: 'server', message: campos?.[c] }))
      // Un cruce con otra campaña (T2) o un cambio que una abierta no admite
      // llega como mensaje, sin campo.
      if (!enCampo.length) notificar.error('No se pudo guardar la campaña', getApiErrorMessage(error))
    }
  }

  return (
    <FormModal
      opened
      onClose={onClose}
      title={campana ? 'Editar campaña' : 'Nueva campaña de documentos'}
      onSubmit={handleSubmit(enviar)}
      submitLabel={campana ? 'Guardar cambios' : 'Guardar campaña'}
      submitting={guardar.isPending}
      closeOnClickOutside={false}
    >
      <Stack gap="md">
        {abierta && (
          <Alert variant="light" color="ocean" icon={<IconInfoCircle size={16} />}>
            La campaña ya está abierta: los servidores ya ven lo que se les pide. Solo cambian el nombre y las
            instrucciones. Para darle más días, use «Prorrogar».
          </Alert>
        )}

        <TextInput
          label="Nombre"
          description="Lo ven los servidores en el Portal."
          placeholder="Ej.: Actualización de cédula y papeleta 2027"
          withAsterisk={obligatorio('nombre')}
          error={errors.nombre?.message}
          {...contained}
          {...register('nombre')}
        />

        <Textarea
          label="Instrucciones"
          description="Para la papeleta, diga de qué proceso electoral la pide."
          autosize
          minRows={2}
          error={errors.instrucciones?.message}
          {...contained}
          {...register('instrucciones')}
        />

        <Controller
          name="tipos_documento"
          control={control}
          render={({ field }) => (
            <Checkbox.Group label="Documentos que pide" withAsterisk={obligatorio('tipos_documento')} value={field.value}
              onChange={(v) => field.onChange(v.filter(esDocumentoIdentidad))}
              error={errors.tipos_documento?.message}>
              <Group gap="xl" mt="xs">
                {OPCIONES_DOCUMENTO_IDENTIDAD.map((o) => (
                  <Checkbox key={o.value} value={o.value} label={o.label} disabled={abierta} />
                ))}
              </Group>
            </Checkbox.Group>
          )}
        />

        <Grid gap="sm">
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="abre_el"
              control={control}
              render={({ field }) => (
                <DatePickerInput label="Abre el" withAsterisk={obligatorio('abre_el')} valueFormat="DD/MM/YYYY"
                  minDate={abierta ? undefined : toDateValue(hoyIso()) ?? undefined}
                  disabled={abierta} error={errors.abre_el?.message} {...contained}
                  value={toDateValue(field.value)}
                  onChange={(d) => {
                    const abreEl = fromDateValue(d)
                    field.onChange(abreEl)
                    // Mientras no toque el cierre, lo sigue a 30 días.
                    if (abreEl && !getFieldState('cierra_el').isDirty) setValue('cierra_el', cierreSugerido(abreEl))
                  }} />
              )}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="cierra_el"
              control={control}
              render={({ field }) => (
                <DatePickerInput label="Cierra el" withAsterisk={obligatorio('cierra_el')} valueFormat="DD/MM/YYYY"
                  disabled={abierta} error={errors.cierra_el?.message} {...contained}
                  value={toDateValue(field.value)}
                  onChange={(d) => field.onChange(fromDateValue(d))} />
              )}
            />
          </Grid.Col>
        </Grid>

        <CamposObligatorios value={contexto}>
          <AlcanceCampanaCampos control={control} errors={errors} exceptoId={campana?.id ?? null} bloqueado={abierta} />
        </CamposObligatorios>
      </Stack>
    </FormModal>
  )
}
