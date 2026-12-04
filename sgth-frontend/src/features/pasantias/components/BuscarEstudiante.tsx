'use client'

import { Alert, Button, Grid, List, Select, Text, TextInput } from '@mantine/core'
import { IconAlertTriangle, IconInfoCircle, IconSearch } from '@tabler/icons-react'
import { Controller, useFormContext } from 'react-hook-form'
import { SEMANTIC_COLOR } from '@/config/design.tokens'
import { useContainedInput } from '@/hooks/useContainedInput'
import { formatFecha } from '@/lib/fecha'
import { OPCIONES_TIPO_DOCUMENTO } from '../constants/pasantias'
import { useBuscarPasante } from '../hooks/usePasantias'
import type { EstudianteData } from '../schemas/pasantia.schema'
import type { PasanteEncontrado } from '../services/tiposPasantia'
import { datosDelEstudiante } from '../utils/formulario'

type ConEstudiante = { pasante: EstudianteData }

interface Props {
  encontrado: PasanteEncontrado | null
  /** `null` cuando cambia el documento: hay que volver a buscar. */
  onEncontrado: (encontrado: PasanteEncontrado | null) => void
}

/**
 * El primer paso del registro: el documento. Si el estudiante ya vino, se
 * cargan sus datos; si es un servidor con vínculo vigente, no se registra
 * (docs/diseno-pasantias.md, 5.1).
 */
export function BuscarEstudiante({ encontrado, onEncontrado }: Props) {
  const contained = useContainedInput()
  const { control, register, trigger, getValues, setValue, formState: { errors } } = useFormContext<ConEstudiante>()
  const buscar = useBuscarPasante()

  const alBuscar = async () => {
    if (!(await trigger(['pasante.tipo_documento', 'pasante.numero_documento']))) return

    const resultado = await buscar.mutateAsync(getValues('pasante.numero_documento').trim())
    if (resultado.pasante) {
      setValue('pasante', datosDelEstudiante(resultado.pasante), { shouldDirty: true })
    }
    onEncontrado(resultado)
  }

  const numero = register('pasante.numero_documento', { onChange: () => onEncontrado(null) })

  return (
    <Grid align="flex-end">
      <Grid.Col span={{ base: 12, sm: 4 }}>
        <Controller
          name="pasante.tipo_documento"
          control={control}
          render={({ field }) => (
            <Select
              label="Documento"
              data={OPCIONES_TIPO_DOCUMENTO}
              allowDeselect={false}
              {...contained}
              value={field.value}
              onChange={(v) => {
                field.onChange(OPCIONES_TIPO_DOCUMENTO.find((o) => o.value === v)?.value ?? 'cedula')
                onEncontrado(null)
              }}
            />
          )}
        />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 5 }}>
        <TextInput
          label="Número"
          withAsterisk
          error={errors.pasante?.numero_documento?.message}
          {...contained}
          {...numero}
          onKeyDown={(e) => {
            if (e.key === 'Enter') {
              e.preventDefault()
              void alBuscar()
            }
          }}
        />
      </Grid.Col>
      <Grid.Col span={{ base: 12, sm: 3 }}>
        <Button variant="light" fullWidth leftSection={<IconSearch size={16} />} loading={buscar.isPending} onClick={alBuscar}>
          Buscar
        </Button>
      </Grid.Col>

      {encontrado?.servidor && (
        <Grid.Col span={12}>
          <Alert color={SEMANTIC_COLOR.danger} icon={<IconAlertTriangle size={18} />} title="Es un servidor con vínculo vigente">
            El documento es de {encontrado.servidor}. Una práctica no se registra como pasantía: puede pedir su certificado laboral.
          </Alert>
        </Grid.Col>
      )}
      {encontrado?.pasante && (
        <Grid.Col span={12}>
          <Alert color={SEMANTIC_COLOR.info} icon={<IconInfoCircle size={18} />} title="Ya estuvo en la institución">
            <Text size="sm">Se cargaron sus datos: revíselos antes de seguir.</Text>
            <List size="sm" mt={4}>
              {encontrado.pasantias.map((p) => (
                <List.Item key={p.id}>
                  {p.modalidad_etiqueta} en {p.unidad ?? 'sin unidad'}, del {formatFecha(p.fecha_inicio)} al {formatFecha(p.fecha_fin_prevista)} · {p.situacion_etiqueta}
                </List.Item>
              ))}
            </List>
          </Alert>
        </Grid.Col>
      )}
      {encontrado && !encontrado.pasante && !encontrado.servidor && (
        <Grid.Col span={12}>
          <Text size="sm" c="dimmed">No está registrado: complete sus datos.</Text>
        </Grid.Col>
      )}
    </Grid>
  )
}
