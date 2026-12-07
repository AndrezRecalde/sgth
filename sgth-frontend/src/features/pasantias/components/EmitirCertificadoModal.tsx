'use client'

import { Alert, Stack, Text, Textarea } from '@mantine/core'
import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { CamposObligatorios, useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useEmitirCertificado } from '../hooks/useCertificado'
import { emitirCertificadoSchema, type EmitirCertificadoFormData } from '../schemas/pasantia.schema'
import type { DatosCertificado } from '../services/certificadoService'

const CAMPOS = Object.keys(emitirCertificadoSchema.shape)

interface Props {
  pasantiaId: number
  datos: DatosCertificado
  onClose: () => void
}

/**
 * Emitir el certificado de culminación o la constancia de horas
 * (docs/diseno-pasantias.md, 6.7). Lo único que se escribe son las
 * actividades: van impresas, así que se revisan antes. Lo demás sale de la
 * pasantía y queda sellado con la emisión.
 */
export function EmitirCertificadoModal({ pasantiaId, datos, onClose }: Props) {
  const contained = useContainedInput()
  const emitir = useEmitirCertificado(pasantiaId)
  const { control, register, handleSubmit, setError, formState: { errors } } = useForm<EmitirCertificadoFormData>({
    resolver: zodResolver(emitirCertificadoSchema),
    defaultValues: { actividades: datos.actividades_sugeridas },
  })
  const { obligatorio, contexto } = useCamposObligatorios(emitirCertificadoSchema, control)
  const anterior = datos.emisiones[0]
  const esCertificado = datos.tipo === 'certificado'

  const enviar = (v: EmitirCertificadoFormData) =>
    emitir.mutateAsync(v.actividades).then(onClose).catch((e) => erroresAlFormulario(e, setError, CAMPOS, null))

  return (
    <FormModal
      opened
      onClose={onClose}
      title={esCertificado ? 'Emitir el certificado de culminación' : 'Emitir la constancia de horas'}
      onSubmit={handleSubmit(enviar)}
      submitLabel={anterior ? 'Emitir de nuevo' : 'Emitir y descargar'}
      submitting={emitir.isPending}
    >
      <CamposObligatorios value={contexto}>
        <Stack gap="sm">
          <Text size="sm" c="dimmed">
            {/* Sin firmante no se llega aquí: la sección no ofrece el botón. */}
            {datos.motivo} Lo firma {datos.firmante.nombre}, {datos.firmante.cargo}.
            El período, el horario y las horas salen de la pasantía.
          </Text>
          {anterior && (
            <Alert variant="light" color="amber">
              Ya se emitió con el código {anterior.codigo}. Si lo emite de nuevo, sale con otro código, y el anterior sigue
              verificando con lo que decía.
            </Alert>
          )}
          <Textarea
            label="Actividades ejecutadas"
            description="Una por línea. Van impresas en el documento."
            autosize
            minRows={5}
            maxRows={14}
            withAsterisk={obligatorio('actividades')}
            error={errors.actividades?.message}
            {...contained}
            {...register('actividades')}
          />
        </Stack>
      </CamposObligatorios>
    </FormModal>
  )
}
