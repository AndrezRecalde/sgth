import { Alert } from '@mantine/core'
import { IconAlertTriangle } from '@tabler/icons-react'
import type { EnvioDeLaDeclaracion } from '@/types/api'
import { alCorregirla } from '../utils/envioDeLaDeclaracion'

/** Al editar una declaración que ya salió en un archivo para la Contraloría. */
export function AvisoDeEnvio({ envio }: { envio: EnvioDeLaDeclaracion }) {
  return (
    <Alert color="amber" variant="light" icon={<IconAlertTriangle size={16} />} py={8}>
      {alCorregirla(envio)}
    </Alert>
  )
}
