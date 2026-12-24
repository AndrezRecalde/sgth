'use client'

import { Alert, type MantineSpacing } from '@mantine/core'
import { IconAlertTriangle } from '@tabler/icons-react'
import { cedulaPareceMalEscrita } from '@/lib/cedula'

interface Props {
  cedula: string | null | undefined
  /** Separación con el campo, si no la pone quien lo contiene. */
  mt?:    MantineSpacing
}

/**
 * Debajo del campo de una cédula que parece mal tecleada. Avisa y no bloquea:
 * el dígito verificador es un indicio, y quien la tiene delante es quien sabe.
 */
export function AvisoCedula({ cedula, mt }: Props) {
  if (!cedulaPareceMalEscrita(cedula)) return null

  return (
    <Alert variant="light" color="amber" icon={<IconAlertTriangle size={16} />} mt={mt}>
      Revise la cédula: el último dígito no corresponde a los nueve anteriores.
      Compárela con el documento; si es correcta, puede continuar.
    </Alert>
  )
}
