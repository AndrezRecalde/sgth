'use client'

import { Grid, NumberInput, Select, Switch, TextInput } from '@mantine/core'
import { Controller, useFormContext, useWatch } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { formatFecha } from '@/lib/fecha'
import { numeroDe } from '@/lib/numero'
import { OPCIONES_ETNIA, OPCIONES_TIPO_DISCAPACIDAD } from '../constants/pasantias'
import { esMenorEn, type EstudianteData } from '../schemas/pasantia.schema'
import { TituloSeccion } from './TituloSeccion'

type ConEstudiante = { pasante: EstudianteData }

interface Props {
  /** El inicio de esta práctica, o hoy mientras no se elige. */
  fechaInicio: string
  /** El de su primera pasantía, si ya vino: si entonces era menor, el representante se conserva. */
  primerInicio?: string | null
}

/**
 * Lo que pide el reporte de equidad (LOSEP, art. 59) y, si es menor de edad,
 * su representante (docs/diseno-pasantias.md, 3.3). Nada de salud (DU4).
 *
 * Los datos del estudiante sirven para todas sus pasantías: si fue menor en la
 * primera, su representante se conserva aunque ahora sea mayor, como lo exige
 * el backend. Antes la sección se medía solo con esta práctica, se escondía al
 * vaciar el nombre, y el error del backend caía en un campo que no estaba en
 * pantalla (revisión del #761).
 */
export function CamposEquidad({ fechaInicio, primerInicio }: Props) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<ConEstudiante>()
  const { register, control, formState: { errors } } = useFormContext<ConEstudiante>()
  const e = errors.pasante
  const [discapacidad, nacimiento, representante] = useWatch({
    control,
    name: ['pasante.tiene_discapacidad', 'pasante.fecha_nacimiento', 'pasante.representante_nombre'],
  })
  const menorAhora = esMenorEn(nacimiento, fechaInicio)
  const menorAntes = !menorAhora && esMenorEn(nacimiento, primerInicio)
  const conRepresentante = menorAhora || menorAntes || Boolean(representante) || Boolean(e?.representante_nombre)
  const porQue = menorAhora
    ? 'Es menor de edad al empezar la práctica.'
    : menorAntes
      ? `Era menor de edad en su pasantía del ${formatFecha(primerInicio)}: el representante se conserva.`
      : 'Es mayor de edad: el representante es opcional.'

  return (
    <Grid>
      <Grid.Col span={12}>
        <TituloSeccion title="Equidad" guia="Para los indicadores que pide la LOSEP (art. 59). No se piden datos de salud." />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <Controller
          name="pasante.autoidentificacion_etnica"
          control={control}
          render={({ field }) => (
            <Select
              label="Autoidentificación étnica"
              placeholder="Sin declarar"
              data={OPCIONES_ETNIA}
              clearable
              {...contained}
              value={field.value ?? null}
              onChange={(v) => field.onChange(OPCIONES_ETNIA.find((o) => o.value === v)?.value ?? null)}
            />
          )}
        />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }} style={{ display: 'flex', alignItems: 'flex-end' }}>
        <Switch label="Tiene discapacidad" {...register('pasante.tiene_discapacidad')} />
      </Grid.Col>
      {discapacidad && (
        <>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="pasante.tipo_discapacidad"
              control={control}
              render={({ field }) => (
                <Select
                  label="Tipo de discapacidad"
                  placeholder="Elija el tipo"
                  data={OPCIONES_TIPO_DISCAPACIDAD}
                  withAsterisk={obligatorio('pasante.tipo_discapacidad')}
                  error={e?.tipo_discapacidad?.message}
                  {...contained}
                  value={field.value ?? null}
                  onChange={(v) => field.onChange(OPCIONES_TIPO_DISCAPACIDAD.find((o) => o.value === v)?.value ?? null)}
                />
              )}
            />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <Controller
              name="pasante.porcentaje_discapacidad"
              control={control}
              render={({ field }) => (
                <NumberInput
                  label="Porcentaje del carné"
                  placeholder="Ej: 40 %"
                  suffix=" %"
                  min={1}
                  max={100}
                  allowDecimal={false}
                  hideControls
                  withAsterisk={obligatorio('pasante.porcentaje_discapacidad')}
                  error={e?.porcentaje_discapacidad?.message}
                  {...contained}
                  value={field.value ?? ''}
                  onChange={(v) => field.onChange(numeroDe(v) ?? null)}
                />
              )}
            />
          </Grid.Col>
        </>
      )}

      {conRepresentante && (
        <>
          <Grid.Col span={12}>
            <TituloSeccion title="Representante legal" guia={porQue} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            {/* El esquema solo conoce esta práctica: lo de la primera lo sabe el backend. */}
            <TextInput label="Nombre del representante" placeholder="Ej: Rosa Cortez" withAsterisk={obligatorio('pasante.representante_nombre') || menorAntes} error={e?.representante_nombre?.message} {...contained} {...register('pasante.representante_nombre')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Cédula del representante" placeholder="Ej: 0801234567" withAsterisk={obligatorio('pasante.representante_documento')} error={e?.representante_documento?.message} {...contained} {...register('pasante.representante_documento')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Parentesco" placeholder="Ej: madre" withAsterisk={obligatorio('pasante.representante_parentesco')} error={e?.representante_parentesco?.message} {...contained} {...register('pasante.representante_parentesco')} />
          </Grid.Col>
          <Grid.Col span={{ base: 12, sm: 6 }}>
            <TextInput label="Teléfono del representante" placeholder="Ej: 0987654321" withAsterisk={obligatorio('pasante.representante_telefono')} error={e?.representante_telefono?.message} {...contained} {...register('pasante.representante_telefono')} />
          </Grid.Col>
        </>
      )}
    </Grid>
  )
}
