import { Button, Group, Menu } from '@mantine/core'
import { IconBan, IconCalendarOff, IconCalendarPlus, IconChevronDown, IconLock } from '@tabler/icons-react'
import { SEMANTIC_COLOR } from '@/config/design.tokens'

export type AccionPasantia = 'cerrar' | 'ampliar' | 'terminar' | 'anular'

/**
 * Lo que Talento Humano hace con una pasantía registrada: cerrarla en su fin
 * y, en el menú, ampliar el plazo, terminarla antes de tiempo o anularla.
 */
export function AccionesPasantia({ onAccion }: { onAccion: (accion: AccionPasantia) => void }) {
  return (
    <Group gap="xs">
      <Button leftSection={<IconLock size={16} />} onClick={() => onAccion('cerrar')}>Cerrar la pasantía</Button>
      <Menu position="bottom-end" withinPortal>
        <Menu.Target>
          <Button variant="default" rightSection={<IconChevronDown size={14} />}>Más</Button>
        </Menu.Target>
        <Menu.Dropdown>
          <Menu.Item leftSection={<IconCalendarPlus size={14} />} onClick={() => onAccion('ampliar')}>Ampliar el plazo</Menu.Item>
          <Menu.Item leftSection={<IconCalendarOff size={14} />} onClick={() => onAccion('terminar')}>Terminar antes de tiempo</Menu.Item>
          <Menu.Divider />
          <Menu.Item color={SEMANTIC_COLOR.danger} leftSection={<IconBan size={14} />} onClick={() => onAccion('anular')}>Anular</Menu.Item>
        </Menu.Dropdown>
      </Menu>
    </Group>
  )
}
