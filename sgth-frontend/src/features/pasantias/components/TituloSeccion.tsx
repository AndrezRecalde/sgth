import { Text } from '@mantine/core'
import { SectionHeading } from '@/components/ui'

interface Props {
  title: string
  /** Qué se escribe en esta parte, en una línea. */
  guia?: React.ReactNode
}

/**
 * El título de una parte del formulario y, debajo, qué va en ella. La guía va
 * aquí y no en la `description` de cada campo, que empuja el campo hacia abajo
 * y lo desalinea de su vecino de fila. Va dentro de un `Grid.Col span={12}`.
 */
export function TituloSeccion({ title, guia }: Props) {
  return (
    <>
      <SectionHeading title={title} mb={guia ? 4 : 0} />
      {guia && <Text size="xs" c="dimmed">{guia}</Text>}
    </>
  )
}
