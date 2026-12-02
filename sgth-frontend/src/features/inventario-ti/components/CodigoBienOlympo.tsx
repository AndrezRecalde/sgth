import { Text } from '@mantine/core'

interface Props {
  codigo: string
  codigoAnterior: string | null
  /** En un teléfono el anterior se deja cortar: entero no le deja sitio a lo demás. */
  partible?: boolean
}

/**
 * El código de un bien de Olympo y, debajo, el anterior: el de la etiqueta
 * vieja que muchos bienes todavía llevan pegada. Si no cabe en una línea, el
 * anterior baja entero, porque cortado en los guiones se lee mal. Lo usan
 * «Mis bienes» y «Bienes institucionales».
 */
export function CodigoBienOlympo({ codigo, codigoAnterior, partible = false }: Props) {
  return (
    <div>
      <Text size="sm" fw={600}>{codigo}</Text>
      {codigoAnterior && (
        <Text size="xs" c="dimmed">
          Anterior: <span style={partible ? undefined : { whiteSpace: 'nowrap' }}>{codigoAnterior}</span>
        </Text>
      )}
    </div>
  )
}
