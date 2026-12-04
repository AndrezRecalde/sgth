'use client'

import { Alert, Stack, Text, TextInput } from '@mantine/core'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { DetailList, FormModal } from '@/components/ui'
import { IconInfoCircle } from '@tabler/icons-react'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useCamposObligatorios } from '@/hooks/useObligatorio'
import { dinero } from '@/lib/dinero'
import { useMovimientoMutations } from '../hooks/useMovimientoMutations'
import {
  dictamenPresupuestarioSchema, type DictamenPresupuestarioFormData,
} from '../schemas/dictamenPresupuestario.schema'
import type { MovimientoPersonal } from '@/types/api'

/*
| Un solo campo, pero con el estándar del proyecto (regla 07): validaba a mano
| con `useState` y, al no haber `<form>`, la tecla Intro no enviaba —había que
| alcanzar el botón con el ratón o con el tabulador—. Desde la revisión de
| diseño de Acciones de Personal (2026-12-02) es un `FormModal`, con su esquema
| en `schemas/` y el `dinero` de `@/lib/dinero` en vez de su copia.
*/

/**
 * Referencia del dictamen presupuestario, pedida en el acto de suscribir.
 *
 * El Art. 105 de la LOSEP no deja comprometer presupuesto sin certificación
 * previa, y el backend lo hace valer: sin esta referencia la transición a
 * Suscrita se rechaza. Antes no había dónde escribirla, así que ninguna acción
 * con efecto económico —subrogación, incremento de remuneración— podía
 * suscribirse desde la aplicación.
 *
 * Es un dato de respaldo, no un cálculo: quien certifica es la Dirección
 * Financiera y lo que se guarda aquí es el número de su oficio o memorando,
 * para que el documento diga contra qué certificación se autorizó.
 */
interface Props {
  opened: boolean
  onClose: () => void
  movimiento: MovimientoPersonal | null
}

export function DictamenPresupuestarioModal({ opened, onClose, movimiento }: Props) {
  const contained = useContainedInput()
  const { transicionar } = useMovimientoMutations()

  const {
    control, register, handleSubmit, reset,
    formState: { errors },
  } = useForm<DictamenPresupuestarioFormData>({
    resolver: zodResolver(dictamenPresupuestarioSchema),
    defaultValues: { referencia: '' },
  })
  // El asterisco de cada campo, del esquema que lo valida (observación O1).
  const { obligatorio } = useCamposObligatorios(dictamenPresupuestarioSchema, control)

  const cerrar = () => {
    reset({ referencia: '' })
    onClose()
  }

  const suscribir = ({ referencia }: DictamenPresupuestarioFormData) => {
    if (!movimiento) return

    transicionar.mutate(
      {
        id: Number(movimiento.id),
        estado: 'suscrita',
        dictamen_presupuestario_ref: referencia,
      },
      { onSuccess: cerrar },
    )
  }

  // El monto que se compromete: la diferencia en una subrogación, la
  // remuneración propuesta en el resto. Se muestra para que quien suscribe vea
  // contra qué cifra está exigiendo la certificación.
  const origen    = movimiento?.remuneracion_origen
  const propuesta = movimiento?.remuneracion_propuesta
  const esSubrogacion = movimiento?.tipo_movimiento === 'subrogacion'

  const comprometido = esSubrogacion && origen != null && propuesta != null
    ? Number(propuesta) - Number(origen)
    : propuesta != null ? Number(propuesta) : null

  return (
    <FormModal
      opened={opened}
      onClose={cerrar}
      title="Suscribir con dictamen presupuestario"
      size="md"
      onSubmit={handleSubmit(suscribir)}
      submitLabel="Suscribir"
      submitting={transicionar.isPending}
    >
      <Stack gap="md">
        <Alert color="ocean" variant="light" icon={<IconInfoCircle size={16} />}>
          Esta acción compromete presupuesto, así que no puede suscribirse sin la
          certificación previa de la Dirección Financiera (Art. 105 LOSEP).
        </Alert>

        {comprometido != null && comprometido > 0 && (
          // Un par etiqueta/valor: `DetailList` (regla 06). Sin color: lo que
          // se compromete es un egreso, y el verde se lee como ingreso (regla 03).
          <DetailList
            columnas={1}
            items={[{
              label: esSubrogacion ? 'Diferencia mensual a pagar' : 'Remuneración mensual',
              value: <Text size="lg" fw={700}>{dinero(comprometido)}</Text>,
            }]}
          />
        )}

        <TextInput
          label="N.º de dictamen o certificación presupuestaria"
          withAsterisk={obligatorio('referencia')}
          placeholder="Ej. DF-CP-2026-0142"
          description="Oficio o memorando con el que la Dirección Financiera certificó la disponibilidad."
          error={errors.referencia?.message}
          data-autofocus
          {...contained}
          {...register('referencia')}
        />
      </Stack>
    </FormModal>
  )
}
