'use client'

import { Stack, Text, Textarea } from '@mantine/core'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { FormModal } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { erroresAlFormulario } from '@/lib/erroresAlFormulario'
import { useProveedorMutations } from '../hooks/useProveedorTicket'
import { devolverProveedorSchema, type DevolverProveedorFormData } from '../schemas/proveedor.schema'
import type { Ticket } from '../services/tipos'

/**
 * Devolver a TIC sin pasarlo al proveedor (§4.1): no corresponde a ese
 * contrato. Solo antes de recibirlo; vuelve al técnico, con el motivo y el
 * aviso por correo.
 */
export function DevolverProveedorModal({ ticket, onClose }: { ticket: Ticket; onClose: () => void }) {
  const contained = useContainedInput()
  const { devolver } = useProveedorMutations()
  const { register, control, handleSubmit, setError, formState: { errors } } = useForm<DevolverProveedorFormData>({
    resolver: zodResolver(devolverProveedorSchema),
    defaultValues: { motivo: '' },
  })
  const { obligatorio } = useCamposObligatorios(devolverProveedorSchema, control)

  const enviar = (v: DevolverProveedorFormData) =>
    devolver.mutateAsync({ id: ticket.id, motivo: v.motivo }).then(onClose)
      .catch((e) => erroresAlFormulario(e, setError, ['motivo'], 'No se pudo devolver el ticket a TIC'))

  return (
    <FormModal opened onClose={onClose} title={`Devolver ${ticket.folio} a TIC`} onSubmit={handleSubmit(enviar)}
      submitLabel="Devolver a TIC" submitting={devolver.isPending}>
      <Stack gap="md">
        <Text size="sm">
          El ticket vuelve a {ticket.tecnico?.nombre ?? 'su técnico'} sin pasar al proveedor, y se le avisa por correo con el motivo.
        </Text>
        <Textarea label="Por qué lo devuelve" withAsterisk={obligatorio('motivo')} autosize minRows={3}
          placeholder="Ej.: El equipo no es de este contrato: es de la compra de 2019."
          error={errors.motivo?.message} {...contained} {...register('motivo')} />
      </Stack>
    </FormModal>
  )
}
