'use client'

import { Button, Grid, Select, Stack, Text } from '@mantine/core'
import { DatePickerInput } from '@mantine/dates'
import { Controller, useForm, useWatch, type DefaultValues } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { ModalFooter, SgthModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { fromDateValue, toDateValue } from '@/lib/fecha'
import type { DeclaracionJuramentada } from '@/types/api'
import { TIPO_DECLARACION_OPTIONS } from '../constants/declaraciones'
import { useDeclaracionMutations } from '../hooks/useDeclaracionMutations'
import { declaracionSchema, type DeclaracionFormData } from '../schemas/declaracion.schema'
import { AvisoDeEnvio } from './AvisoDeEnvio'
import { BuscarServidorSelect } from './BuscarServidorSelect'
import { ConstanciaDeLaDeclaracion } from './ConstanciaDeLaDeclaracion'
import { VinculoDeLaDeclaracion } from './VinculoDeLaDeclaracion'

interface Props {
  opened: boolean
  onClose: () => void
  /** El del expediente abierto. Sin él, el formulario pide elegir al servidor. */
  servidorId?: number
  initialValues?: DeclaracionJuramentada | null
  /** De quién es, al corregirla fuera de su expediente. */
  titular?: { nombre: string; cedula: string }
}

function valoresIniciales(servidorId?: number, d?: DeclaracionJuramentada | null): DefaultValues<DeclaracionFormData> {
  return {
    ...(servidorId === undefined ? {} : { servidor_id: servidorId }),
    tipo_declaracion:  d?.tipo_declaracion ?? 'inicio_gestion',
    fecha_declaracion: d?.fecha_declaracion?.split('T')[0] ?? '',
    codigo_barras:     d?.codigo_barras ?? '',
    contrato_id:       d?.contrato_id ?? null,
    persona_expuesta:  d?.persona_expuesta == null ? null : d.persona_expuesta ? 'si' : 'no',
    documento:         null,
  }
}

// El padre lo monta con `key` por declaración: los valores iniciales bastan.
export function DeclaracionModal({ opened, onClose, servidorId, initialValues, titular }: Props) {
  const contained = useContainedInput()
  const { crear, editar } = useDeclaracionMutations()
  const isEditing = !!initialValues
  const eligeServidor = servidorId === undefined && !isEditing
  const guardando = crear.isPending || editar.isPending

  const {
    control, handleSubmit, reset, resetField, setError, setValue, formState: { errors },
  } = useForm<DeclaracionFormData>({
    resolver: zodResolver(declaracionSchema),
    defaultValues: valoresIniciales(initialValues?.servidor_id ?? servidorId, initialValues),
  })
  const { obligatorio } = useCamposObligatorios(declaracionSchema, control)
  const [elServidor, tipo, fecha, personaExpuesta] = useWatch({
    control, name: ['servidor_id', 'tipo_declaracion', 'fecha_declaracion', 'persona_expuesta'],
  })

  const cerrar = () => {
    reset(valoresIniciales(servidorId))
    onClose()
  }

  const guardar = (alTerminar: (data: DeclaracionFormData) => void) => (data: DeclaracionFormData) => {
    const guardado = initialValues
      ? editar.mutateAsync({ id: initialValues.id, data })
      : crear.mutateAsync(data)

    return guardado.then(() => alTerminar(data)).catch((e) => erroresAlFormulario(
      e, setError, Object.keys(declaracionSchema.shape), 'No se pudo guardar la declaración',
    ))
  }

  // Se quedan el tipo y la fecha: las constancias suelen llegar en grupo.
  const seguirConOtra = ({ tipo_declaracion, fecha_declaracion }: DeclaracionFormData) =>
    reset({ ...valoresIniciales(servidorId), tipo_declaracion, fecha_declaracion })

  return (
    <SgthModal
      opened={opened}
      onClose={cerrar}
      title={isEditing ? 'Editar declaración' : 'Registrar declaración juramentada'}
      size="lg"
      closeOnClickOutside={!guardando}
      closeOnEscape={!guardando}
    >
      <form onSubmit={handleSubmit(guardar(cerrar))} noValidate>
        <Stack gap="sm">
          {titular && (
            <Text size="sm">
              <Text span fw={500}>{titular.nombre}</Text>
              <Text span c="dimmed"> · {titular.cedula}</Text>
            </Text>
          )}
          {initialValues?.envio && <AvisoDeEnvio envio={initialValues.envio} />}
          {eligeServidor && (
            <BuscarServidorSelect
              label="Servidor"
              required={obligatorio('servidor_id')}
              value={elServidor ?? null}
              onChange={(id) => {
                // El vínculo elegido era del servidor anterior.
                setValue('contrato_id', null)
                if (id === null) resetField('servidor_id')
                else setValue('servidor_id', id, { shouldValidate: true })
              }}
              error={errors.servidor_id?.message}
            />
          )}
          <Grid>
            <Grid.Col span={{ base: 12, sm: 6 }}>
              <Controller
                name="tipo_declaracion"
                control={control}
                render={({ field }) => (
                  <Select
                    label="Tipo de declaración"
                    data={TIPO_DECLARACION_OPTIONS}
                    allowDeselect={false}
                    withAsterisk={obligatorio('tipo_declaracion')}
                    {...contained}
                    value={field.value}
                    onChange={(v) => {
                      field.onChange(v)
                      // Cada tipo propone su vínculo: el elegido era para el otro.
                      setValue('contrato_id', null)
                    }}
                    error={errors.tipo_declaracion?.message}
                  />
                )}
              />
            </Grid.Col>
            <Grid.Col span={{ base: 12, sm: 6 }}>
              <Controller
                name="fecha_declaracion"
                control={control}
                render={({ field }) => (
                  <DatePickerInput
                    label="Fecha de declaración"
                    placeholder="Seleccionar fecha"
                    valueFormat="DD/MM/YYYY"
                    clearable
                    withAsterisk={obligatorio('fecha_declaracion')}
                    // Una declaración ya presentada: el backend rechaza el futuro.
                    maxDate={new Date()}
                    {...contained}
                    value={toDateValue(field.value)}
                    onChange={(d) => field.onChange(fromDateValue(d))}
                    error={errors.fecha_declaracion?.message}
                  />
                )}
              />
            </Grid.Col>
          </Grid>

          <Controller
            name="contrato_id"
            control={control}
            render={({ field }) => (
              <VinculoDeLaDeclaracion
                servidorId={elServidor}
                tipo={tipo}
                fecha={fecha}
                value={field.value}
                onChange={field.onChange}
                error={errors.contrato_id?.message}
                esPersonaExpuesta={personaExpuesta === 'si'}
              />
            )}
          />

          <ConstanciaDeLaDeclaracion
            control={control}
            errors={errors}
            archivoActual={initialValues?.documento_nombre_archivo ?? null}
          />
        </Stack>

        <ModalFooter
          onCancel={cerrar}
          submitLabel={isEditing ? 'Guardar cambios' : 'Registrar declaración'}
          submitting={guardando}
          leftSection={!isEditing && (
            <Button variant="subtle" disabled={guardando} onClick={handleSubmit(guardar(seguirConOtra))}>
              Registrar y seguir con otra
            </Button>
          )}
        />
      </form>
    </SgthModal>
  )
}
