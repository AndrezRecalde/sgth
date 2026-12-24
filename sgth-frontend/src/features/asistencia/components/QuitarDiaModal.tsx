'use client'

import { useState } from 'react'
import { Radio, Stack, Text } from '@mantine/core'
import { ModalFooter, SgthModal } from '@/components/ui'
import { formatFecha } from '@/lib/fecha'
import { useQuitarDia } from '../hooks/useFeriados'
import type { DiaNoLaborable } from '../services/feriadoService'
import { AvisoDeTramites } from './AvisoDeTramites'

/**
 * Quitar un día registrado a mano. Si se repite cada año hay que decir desde
 * cuándo, y por eso no basta `confirmar()`.
 */
export function QuitarDiaModal({ dia, onClose }: { dia: DiaNoLaborable | null; onClose: () => void }) {
  return dia ? <Contenido key={dia.clave} dia={dia} onClose={onClose} /> : null
}

function Contenido({ dia, onClose }: { dia: DiaNoLaborable; onClose: () => void }) {
  const [alcance, setAlcance] = useState('este')
  const quitar = useQuitarDia()

  return (
    <SgthModal opened onClose={onClose} title="Quitar el día no laborable" size="md">
      <Stack gap="sm">
        <Text size="sm">
          El {formatFecha(dia.descanso)} volverá a contar en los plazos: se quita <b>{dia.nombre}</b>.
        </Text>
        {dia.se_repite && (
          <Radio.Group label="Se repite cada año" value={alcance} onChange={setAlcance}>
            <Stack gap="xs" mt="xs">
              <Radio value="este" label={`Quitarlo solo de ${dia.anio}`} />
              <Radio value="siguientes" label={`Quitarlo de ${dia.anio} y de los años siguientes`} />
            </Stack>
          </Radio.Group>
        )}
        <AvisoDeTramites fecha={dia.descanso} vuelveAContar />
      </Stack>
      <ModalFooter
        onCancel={onClose}
        submitLabel="Quitar"
        destructiva
        submitting={quitar.isPending}
        onSubmit={() => quitar.mutate(
          { dia, tambienLosSiguientes: dia.se_repite && alcance === 'siguientes' },
          { onSuccess: onClose },
        )}
      />
    </SgthModal>
  )
}
