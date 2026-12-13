'use client'

import { Checkbox, Grid, Group, NumberInput, Select, Text, Textarea } from '@mantine/core'
import { TimeInput } from '@mantine/dates'
import { Controller, useFormContext, useWatch } from 'react-hook-form'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useTodasUnidades } from '@/features/estructura/hooks/useUnidades'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { numeroDe } from '@/lib/numero'
import { DIAS_SEMANA } from '../constants/pasantias'
import type { PracticaData } from '../schemas/pasantia.schema'
import { CampoFecha } from './CampoFecha'
import { CamposMinisterio } from './CamposMinisterio'
import { horasEntre } from '../utils/horario'

const TOPE_SEMANAL = 30

interface Props {
  /** Al corregir se registra también la salida del IESS. */
  conSalidaIess?: boolean
}

/**
 * Dónde y cuándo hace la práctica en el GADPE (docs/diseno-pasantias.md, 6.4).
 * El tutor no se elige aquí: es el jefe de la unidad, y él lo cambia (D13).
 */
export function CamposJornada({ conSalidaIess = false }: Props) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<PracticaData>()
  const { register, control, formState: { errors } } = useFormContext<PracticaData>()
  const [modalidad, dias, entrada, salida] = useWatch({ control, name: ['modalidad', 'dias_jornada', 'hora_entrada', 'hora_salida'] })
  const { data: unidades = [] } = useTodasUnidades()

  const diarias = horasEntre(entrada, salida)
  const semanales = Math.round(diarias * (dias?.length ?? 0) * 100) / 100
  const finDeSemana = (dias ?? []).some((d) => d >= 6)
  const pagada = modalidad === 'pasantia'

  return (
    <Grid>
      <Grid.Col span={12}>
        <Controller
          name="unidad_administrativa_id"
          control={control}
          render={({ field }) => (
            <Select
              label="Unidad donde hace la práctica"
              description="Su jefe queda como tutor; puede designar a otro servidor de la unidad."
              searchable
              allowDeselect={false}
              data={unidades.map((u) => ({ value: String(u.id), label: u.nombre ?? '' }))}
              withAsterisk={obligatorio('unidad_administrativa_id')}
              error={errors.unidad_administrativa_id?.message}
              {...contained}
              value={field.value ? String(field.value) : null}
              onChange={(v) => field.onChange(v ? Number(v) : undefined)}
            />
          )}
        />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <CampoFecha control={control} name="fecha_inicio" label="Fecha de inicio" error={errors.fecha_inicio?.message} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <CampoFecha control={control} name="fecha_fin_prevista" label="Fecha de fin prevista" error={errors.fecha_fin_prevista?.message} />
      </Grid.Col>

      <Grid.Col span={12}>
        <Controller
          name="dias_jornada"
          control={control}
          render={({ field }) => (
            <Checkbox.Group
              label="Días de la jornada"
              description="Marque los días en que asiste al GADPE."
              withAsterisk={obligatorio('dias_jornada')}
              error={errors.dias_jornada?.message}
              value={(field.value ?? []).map(String)}
              onChange={(v) => field.onChange(v.map(Number).sort((a, b) => a - b))}
            >
              <Group mt="xs" gap="md">
                {DIAS_SEMANA.map((d) => <Checkbox key={d.value} value={String(d.value)} label={d.corto} aria-label={d.label} />)}
              </Group>
            </Checkbox.Group>
          )}
        />
      </Grid.Col>
      {/* Sin las horas de la institución, el horario toma la fila entera: si no, quedaba media vacía. */}
      <Grid.Col span={{ base: 12, sm: pagada ? 6 : 3 }}>
        <TimeInput label="Hora de entrada" withAsterisk={obligatorio('hora_entrada')} error={errors.hora_entrada?.message} {...contained} {...register('hora_entrada')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: pagada ? 6 : 3 }}>
        <TimeInput label="Hora de salida" withAsterisk={obligatorio('hora_salida')} error={errors.hora_salida?.message} {...contained} {...register('hora_salida')} />
      </Grid.Col>
      {!pagada && (
        <Grid.Col span={{ base: 12, sm: 6 }}>
          <Controller
            name="horas_requeridas"
            control={control}
            render={({ field }) => (
              <NumberInput
                label="Horas que pide la institución"
                placeholder="Ej: 240, según el oficio"
                min={1}
                allowDecimal={false}
                hideControls
                error={errors.horas_requeridas?.message}
                {...contained}
                value={field.value ?? ''}
                onChange={(v) => field.onChange(numeroDe(v) ?? null)}
              />
            )}
          />
        </Grid.Col>
      )}
      {semanales > 0 && (
        <Grid.Col span={12}>
          {/* A la vista: en la del Ministerio el tope impide guardar; en las prácticas solo avisa (D5). */}
          <Text size="xs" c={semanales > TOPE_SEMANAL ? SEMANTIC_COLOR.warning : 'dimmed'}>
            {diarias} horas al día, {semanales} a la semana
            {semanales > TOPE_SEMANAL && ` · pasa de ${TOPE_SEMANAL}`}
            {finDeSemana && ' · incluye fin de semana: jornada diferenciada'}
          </Text>
        </Grid.Col>
      )}

      <Grid.Col span={12}>
        <Textarea
          label="Actividades planificadas"
          description="Una por línea. Solo las convenidas y afines a sus estudios."
          placeholder={'Ej: Levantamiento de procesos de la unidad\nApoyo en la digitalización del archivo'}
          autosize
          minRows={3}
          withAsterisk={obligatorio('actividades_planificadas')}
          error={errors.actividades_planificadas?.message}
          {...contained}
          {...register('actividades_planificadas')}
        />
      </Grid.Col>

      {pagada && <CamposMinisterio conSalidaIess={conSalidaIess} />}
    </Grid>
  )
}
