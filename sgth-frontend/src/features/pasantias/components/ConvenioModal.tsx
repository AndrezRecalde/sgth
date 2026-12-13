'use client'

import { Checkbox, FileInput, Grid, Group, Select, Textarea, TextInput } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { BuscarServidorSelect } from '@/features/expediente/components/BuscarServidorSelect'
import { useContainedInput } from '@/hooks/useContainedInput'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useGuardarConvenio } from '../hooks/useConvenios'
import { useInstituciones } from '../hooks/useInstituciones'
import { useModalidades } from '../hooks/useModalidades'
import { convenioSchema, type ConvenioFormData } from '../schemas/convenio.schema'
import type { Convenio } from '../services/conveniosService'
import { CampoFecha } from './CampoFecha'
import { TituloSeccion } from './TituloSeccion'

interface Props {
  opened: boolean
  /** El que se corrige; sin él, uno nuevo. */
  convenio: Convenio | null
  onClose: () => void
}

const CAMPOS = Object.keys(convenioSchema.shape)

/** Un convenio del GADPE con una institución educativa (docs/diseno-pasantias.md, 6.8). */
export function ConvenioModal({ opened, convenio, onClose }: Props) {
  // Se monta al abrir: arranca con el elegido sin resetear desde un efecto.
  return opened ? <Formulario key={convenio?.id ?? 'nuevo'} convenio={convenio} onClose={onClose} /> : null
}

function Formulario({ convenio, onClose }: { convenio: Convenio | null; onClose: () => void }) {
  const contained = useContainedInput()
  const guardar = useGuardarConvenio()
  const { data: instituciones = [] } = useInstituciones({ activa: true })
  const { data: modalidades = [] } = useModalidades()

  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<ConvenioFormData>({
    resolver: zodResolver(convenioSchema),
    defaultValues: {
      ...(convenio ? { institucion_educativa_id: convenio.institucion_educativa_id } : {}),
      numero: convenio?.numero ?? '',
      objeto: convenio?.objeto ?? '',
      modalidades: convenio?.modalidades.map((m) => m.modalidad) ?? [],
      fecha_suscripcion: convenio?.fecha_suscripcion ?? null,
      vigente_desde: convenio?.vigente_desde ?? '',
      vigente_hasta: convenio?.vigente_hasta ?? null,
      administrador_servidor_id: convenio?.administrador_servidor_id ?? null,
      observacion: convenio?.observacion ?? '',
      archivo: null,
    },
  })
  const { obligatorio, contexto } = useCamposObligatorios(convenioSchema, control)

  // La institución de un convenio que se corrige se ofrece aunque esté desactivada.
  const opcionesInstitucion = instituciones.map((i) => ({ value: String(i.id), label: i.siglas ? `${i.nombre} (${i.siglas})` : i.nombre }))
  if (convenio && !opcionesInstitucion.some((o) => o.value === String(convenio.institucion_educativa_id))) {
    opcionesInstitucion.unshift({ value: String(convenio.institucion_educativa_id), label: convenio.institucion ?? 'Institución' })
  }

  const enviar = (v: ConvenioFormData) =>
    guardar
      .mutateAsync({
        id: convenio?.id,
        data: { ...v, objeto: v.objeto?.trim() || null, observacion: v.observacion?.trim() || null },
      })
      .then(onClose)
      .catch((e) => erroresAlFormulario(e, setError, CAMPOS, null))

  return (
    <FormModal
      opened
      onClose={onClose}
      title={convenio ? 'Corregir convenio' : 'Registrar convenio'}
      onSubmit={handleSubmit(enviar)}
      submitLabel={convenio ? 'Guardar cambios' : 'Registrar convenio'}
      submitting={guardar.isPending}
      size="lg"
    >
      <CamposObligatorios value={contexto}>
        <Grid>
          <Grid.Col span={12}><TituloSeccion title="Datos del convenio" guia="Como figuran en el convenio firmado." /></Grid.Col>
          <Grid.Col span={12}>
            <Controller
              name="institucion_educativa_id"
              control={control}
              render={({ field }) => (
                <Select
                  label="Institución educativa"
                  placeholder="Elija la institución con la que se firmó"
                  searchable
                  allowDeselect={false}
                  nothingFoundMessage="Regístrela antes en Instituciones educativas"
                  data={opcionesInstitucion}
                  withAsterisk={obligatorio('institucion_educativa_id')}
                  error={errors.institucion_educativa_id?.message}
                  {...contained}
                  value={field.value ? String(field.value) : null}
                  onChange={(v) => field.onChange(v ? Number(v) : undefined)}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Convenio N.º" placeholder="Ej: GADPE-UTLVTE-2026-001" withAsterisk={obligatorio('numero')} error={errors.numero?.message} {...contained} {...register('numero')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <CampoFecha control={control} name="fecha_suscripcion" label="Fecha de suscripción" error={errors.fecha_suscripcion?.message} pasada />
          </Grid.Col>
          <Grid.Col span={12}>
            <Textarea label="Objeto" placeholder="Ej: Pasantías y prácticas preprofesionales de los estudiantes de la Facultad de Ingenierías" autosize minRows={2} error={errors.objeto?.message} {...contained} {...register('objeto')} />
          </Grid.Col>

          <Grid.Col span={12}>
            <TituloSeccion title="Vigencia" guia="Desde cuándo y hasta cuándo rige. Si el convenio no tiene fecha de fin, deje vacía la segunda." />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <CampoFecha control={control} name="vigente_desde" label="Vigente desde" error={errors.vigente_desde?.message} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <CampoFecha control={control} name="vigente_hasta" label="Vigente hasta" placeholder="Sin fecha de fin" error={errors.vigente_hasta?.message} />
          </Grid.Col>

          <Grid.Col span={12}>
            <Controller
              name="modalidades"
              control={control}
              render={({ field }) => (
                <Checkbox.Group
                  label="Modalidades que cubre"
                  description="Solo se podrán registrar estudiantes de las modalidades que marque."
                  withAsterisk={obligatorio('modalidades')}
                  error={errors.modalidades?.message}
                  value={field.value}
                  onChange={(v) => field.onChange(v)}
                >
                  <Group mt="xs" gap="md">
                    {modalidades.map((m) => <Checkbox key={m.modalidad} value={m.modalidad} label={m.etiqueta} />)}
                  </Group>
                </Checkbox.Group>
              )}
            />
          </Grid.Col>

          <Grid.Col span={12}>
            <TituloSeccion title="Administración y documento" guia="El servidor del GADPE que vela por el cumplimiento del convenio, y el PDF firmado si ya lo tiene." />
          </Grid.Col>
          <Grid.Col span={12}>
            <Controller
              name="administrador_servidor_id"
              control={control}
              render={({ field }) => (
                <BuscarServidorSelect
                  label="Administrador del convenio"
                  value={field.value ?? null}
                  onChange={field.onChange}
                  error={errors.administrador_servidor_id?.message}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={12}>
            <Controller
              name="archivo"
              control={control}
              render={({ field }) => (
                <FileInput
                  label="PDF del convenio firmado"
                  placeholder={convenio?.tiene_documento ? 'Ya tiene uno: elija otro para reemplazarlo' : 'Elija el PDF escaneado'}
                  accept="application/pdf"
                  clearable
                  error={errors.archivo?.message}
                  {...contained}
                  value={field.value ?? null}
                  onChange={field.onChange}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={12}>
            <Textarea label="Observación" placeholder="Ej: Renueva el convenio de 2023" autosize minRows={2} error={errors.observacion?.message} {...contained} {...register('observacion')} />
          </Grid.Col>
        </Grid>
      </CamposObligatorios>
    </FormModal>
  )
}
