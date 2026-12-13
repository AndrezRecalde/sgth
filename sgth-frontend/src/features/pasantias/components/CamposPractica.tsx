'use client'

import { Grid, Select, TextInput } from '@mantine/core'
import { Controller, useFormContext, useWatch } from 'react-hook-form'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useObligatorio } from '@/hooks/useObligatorio'
import { formatFecha } from '@/lib/fecha'
import { useConvenios } from '../hooks/useConvenios'
import { useInstituciones } from '../hooks/useInstituciones'
import { useModalidades } from '../hooks/useModalidades'
import type { PracticaData } from '../schemas/pasantia.schema'
import type { Pasantia } from '../services/tiposPasantia'
import { CampoFecha } from './CampoFecha'
import { TituloSeccion } from './TituloSeccion'

interface Props {
  /** La que se corrige: su modalidad e institución se ofrecen aunque ya estén apagadas. */
  actual?: Pasantia
}

/**
 * De dónde viene el estudiante: la modalidad, la institución educativa, el
 * convenio y el oficio con que lo envía (docs/diseno-pasantias.md, 6.4 y 6.8).
 */
export function CamposPractica({ actual }: Props) {
  const contained = useContainedInput()
  const obligatorio = useObligatorio<PracticaData>()
  const { register, control, getValues, setValue, formState: { errors } } = useFormContext<PracticaData>()
  const [modalidad, institucionId] = useWatch({ control, name: ['modalidad', 'institucion_educativa_id'] })

  const { data: modalidades = [] } = useModalidades()
  const { data: instituciones = [] } = useInstituciones({ activa: true })
  const { data: convenios = [] } = useConvenios()

  const opcionesModalidad = modalidades
    .filter((m) => m.activa || m.modalidad === actual?.modalidad)
    .map((m) => ({ value: m.modalidad, label: m.etiqueta }))
  const opcionesInstitucion = instituciones.map((i) => ({ value: String(i.id), label: i.siglas ? `${i.nombre} (${i.siglas})` : i.nombre }))
  if (actual && !opcionesInstitucion.some((o) => o.value === String(actual.institucion_educativa_id))) {
    opcionesInstitucion.unshift({ value: String(actual.institucion_educativa_id), label: actual.institucion ?? 'Institución' })
  }
  // Los de esa institución que cubren la modalidad y no terminaron. Si rige en
  // todas las fechas lo comprueba el backend, que ya las tiene.
  const opcionesConvenio = convenios
    .filter((c) => c.institucion_educativa_id === institucionId && c.modalidades.some((m) => m.modalidad === modalidad))
    .filter((c) => !['vencido', 'terminado'].includes(c.situacion) || c.id === actual?.convenio_id)
    .map((c) => ({ value: String(c.id), label: `N.º ${c.numero} · ${c.vigente_hasta ? `hasta el ${formatFecha(c.vigente_hasta)}` : 'sin fecha de fin'}` }))

  return (
    <Grid>
      <Grid.Col span={12}>
        <TituloSeccion
          title="Modalidad e institución"
          guia="El convenio se ofrece solo si la institución tiene uno que cubra la modalidad. En las prácticas, el oficio puede bastar."
        />
      </Grid.Col>
      {/* A lo ancho: a media fila se cortaban los nombres largos de las instituciones. */}
      <Grid.Col span={12}>
        <Controller
          name="modalidad"
          control={control}
          render={({ field }) => (
            <Select
              label="Modalidad"
              placeholder="Elija cómo llega el estudiante"
              data={opcionesModalidad}
              allowDeselect={false}
              withAsterisk={obligatorio('modalidad')}
              error={errors.modalidad?.message}
              {...contained}
              value={field.value ?? null}
              onChange={(v) => {
                const nueva = modalidades.find((m) => m.modalidad === v)?.modalidad
                field.onChange(nueva)
                // Un convenio que no cubre la nueva se quita: si no, quedaba
                // guardado sin verse y el backend lo rechazaba bajo un
                // selector en blanco (revisión del #761).
                const convenio = convenios.find((c) => c.id === getValues('convenio_id'))
                if (convenio && !convenio.modalidades.some((m) => m.modalidad === nueva)) setValue('convenio_id', null)
              }}
            />
          )}
        />
      </Grid.Col>
      <Grid.Col span={12}>
        <Controller
          name="institucion_educativa_id"
          control={control}
          render={({ field }) => (
            <Select
              label="Institución educativa"
              placeholder="Elija la institución que envía al estudiante"
              searchable
              allowDeselect={false}
              nothingFoundMessage="Regístrela antes en Instituciones educativas"
              data={opcionesInstitucion}
              withAsterisk={obligatorio('institucion_educativa_id')}
              error={errors.institucion_educativa_id?.message}
              {...contained}
              value={field.value ? String(field.value) : null}
              onChange={(v) => {
                field.onChange(v ? Number(v) : undefined)
                setValue('convenio_id', null)
              }}
            />
          )}
        />
      </Grid.Col>
      <Grid.Col span={12}>
        <Controller
          name="convenio_id"
          control={control}
          render={({ field }) => (
            <Select
              label="Convenio"
              placeholder={modalidad === 'pasantia' ? 'Elija el convenio' : 'Opcional: basta el oficio'}
              data={opcionesConvenio}
              clearable
              nothingFoundMessage="Esa institución no tiene un convenio que cubra la modalidad"
              withAsterisk={obligatorio('convenio_id')}
              error={errors.convenio_id?.message}
              {...contained}
              value={field.value ? String(field.value) : null}
              onChange={(v) => field.onChange(v ? Number(v) : null)}
            />
          )}
        />
      </Grid.Col>

      <Grid.Col span={12}>
        <TituloSeccion title="Oficio de la institución educativa" guia="El oficio con que la institución pide que el estudiante haga su práctica en el GADPE." />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput label="Oficio N.º" placeholder="Ej: UTLVTE-FCI-2026-0450-O" withAsterisk={obligatorio('oficio_institucion_numero')} error={errors.oficio_institucion_numero?.message} {...contained} {...register('oficio_institucion_numero')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <CampoFecha control={control} name="oficio_institucion_fecha" label="Fecha del oficio" error={errors.oficio_institucion_fecha?.message} pasada />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput label="Firmado por" placeholder="Ej: Ing. Carlos Mina" withAsterisk={obligatorio('oficio_institucion_firmante')} error={errors.oficio_institucion_firmante?.message} {...contained} {...register('oficio_institucion_firmante')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput label="Cargo de quien firma" placeholder="Ej: Decano de la Facultad de Ingenierías" withAsterisk={obligatorio('oficio_institucion_cargo')} error={errors.oficio_institucion_cargo?.message} {...contained} {...register('oficio_institucion_cargo')} />
      </Grid.Col>

      <Grid.Col span={12}><TituloSeccion title="Estudios" guia="Lo que cursa el estudiante en esa institución." /></Grid.Col>
      <Grid.Col span={{ base: 12, sm: 8 }}>
        <TextInput label="Carrera" placeholder="Ej: Ingeniería en Sistemas" withAsterisk={obligatorio('carrera')} error={errors.carrera?.message} {...contained} {...register('carrera')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 4 }}>
        <TextInput label="Nivel o semestre" placeholder="Ej: octavo semestre" error={errors.nivel?.message} {...contained} {...register('nivel')} />
      </Grid.Col>
      <Grid.Col span={12}>
        <TituloSeccion title="Tutor académico" guia="El docente de la institución que acompaña la práctica. Es opcional; el convenio lo nombra si está." />
      </Grid.Col>
      <Grid.Col span={12}>
        <TextInput label="Nombre del tutor académico" placeholder="Ej: Mgs. Ana Quiñónez" error={errors.tutor_academico_nombre?.message} {...contained} {...register('tutor_academico_nombre')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput label="Correo del tutor" placeholder="Ej: aquinonez@universidad.edu.ec" error={errors.tutor_academico_correo?.message} {...contained} {...register('tutor_academico_correo')} />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 6 }}>
        <TextInput label="Teléfono del tutor" placeholder="Ej: 0991234567" error={errors.tutor_academico_telefono?.message} {...contained} {...register('tutor_academico_telefono')} />
      </Grid.Col>
      {/* El oficio de aceptación se numera y firma en Quipux; aquí se anota su número (DU6). */}
      {actual && (
        <>
          <Grid.Col span={12}>
            <TituloSeccion title="Oficio de aceptación" guia="Anote su número cuando el oficio esté firmado en Quipux: el convenio individual lo cita." />
          </Grid.Col>
          <Grid.Col span={12}>
            <TextInput label="Oficio de aceptación N.º (Quipux)" placeholder="Ej: GADPE-DTH-2026-0123-O" error={errors.oficio_aceptacion_quipux?.message} {...contained} {...register('oficio_aceptacion_quipux')} />
          </Grid.Col>
        </>
      )}
    </Grid>
  )
}
