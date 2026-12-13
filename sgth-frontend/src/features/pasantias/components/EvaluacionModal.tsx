'use client'

import { Group, SegmentedControl, Stack, Text, Textarea } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useGuardarEvaluacion } from '../hooks/useCierre'
import { evaluacionSchema, type EvaluacionFormData } from '../schemas/pasantia.schema'
import type { DatosEvaluacion } from '../services/tiposPasantia'

const NOTAS = ['1', '2', '3', '4', '5']
const RESULTADOS = [{ value: 'favorable', label: 'Favorable' }, { value: 'no_favorable', label: 'No favorable' }]

interface Props {
  pasantiaId: number
  datos: DatosEvaluacion
  onClose: () => void
}

/**
 * La evaluación final del tutor (docs/diseno-pasantias.md, 6.6): corta, para
 * no repetir el formato de la institución educativa. El total va sobre 100.
 */
export function EvaluacionModal({ pasantiaId, datos, onClose }: Props) {
  const contained = useContainedInput()
  const guardar = useGuardarEvaluacion(pasantiaId)
  const actual = datos.evaluacion
  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<EvaluacionFormData>({
    resolver: zodResolver(evaluacionSchema),
    defaultValues: {
      criterios: Object.fromEntries((actual?.criterios ?? []).map((c) => [c.clave, c.valor])),
      resultado: actual?.resultado,
      fortalezas: actual?.fortalezas ?? '',
      por_mejorar: actual?.por_mejorar ?? '',
    },
  })
  const notas = useWatch({ control, name: 'criterios' }) ?? {}
  const suma = datos.criterios.reduce((total, c) => total + (notas[c.clave] ?? 0), 0)
  const completa = datos.criterios.every((c) => notas[c.clave])
  const puntaje = Math.round((suma / (5 * datos.criterios.length)) * 1000) / 10

  const enviar = (v: EvaluacionFormData) =>
    !completa ? setError('criterios', { message: 'Califique todos los criterios' }) : guardar
      .mutateAsync({ ...v, fortalezas: v.fortalezas?.trim() || null, por_mejorar: v.por_mejorar?.trim() || null })
      .then(onClose)
      .catch((e) => erroresAlFormulario(e, setError, ['resultado', 'fortalezas', 'por_mejorar'], 'Revise la evaluación'))

  return (
    <FormModal opened onClose={onClose} title="Evaluación final" onSubmit={handleSubmit(enviar)} submitLabel="Guardar la evaluación" submitting={guardar.isPending} size="lg">
      <Stack gap="sm">
        <Text size="sm" c="dimmed">Califique cada criterio de 1 (muy bajo) a 5 (excelente).</Text>
        {datos.criterios.map((c) => (
          <Controller
            key={c.clave}
            name={`criterios.${c.clave}`}
            control={control}
            render={({ field }) => (
              <Group justify="space-between" wrap="wrap" gap="xs">
                <Text size="sm">{c.etiqueta}</Text>
                <SegmentedControl
                  size="xs"
                  data={NOTAS}
                  aria-label={c.etiqueta}
                  value={field.value ? String(field.value) : ''}
                  onChange={(v) => field.onChange(Number(v))}
                />
              </Group>
            )}
          />
        ))}
        {errors.criterios && <Text size="xs" c="red">Califique todos los criterios.</Text>}
        <Text size="sm" fw={600}>{completa ? `Puntaje: ${puntaje} sobre 100` : 'Puntaje: califique todos los criterios'}</Text>

        <Controller
          name="resultado"
          control={control}
          render={({ field }) => (
            <Stack gap={4}>
              <Text size="sm" fw={500}>Resultado</Text>
              <SegmentedControl data={RESULTADOS} value={field.value ?? ''} onChange={(v) => field.onChange(RESULTADOS.find((r) => r.value === v)?.value)} />
              {errors.resultado && <Text size="xs" c="red">{errors.resultado.message}</Text>}
            </Stack>
          )}
        />
        <Textarea label="Fortalezas" placeholder="Ej: Puntualidad y buena disposición para aprender" autosize minRows={2} error={errors.fortalezas?.message} {...contained} {...register('fortalezas')} />
        <Textarea label="Aspectos por mejorar" placeholder="Ej: La redacción de informes" autosize minRows={2} error={errors.por_mejorar?.message} {...contained} {...register('por_mejorar')} />
      </Stack>
    </FormModal>
  )
}
