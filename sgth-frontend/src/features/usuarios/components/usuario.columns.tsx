import { Text, Switch, Tooltip, Group, Stack } from '@mantine/core'
import {
  IconEdit, IconKey, IconShieldCheck, IconUserOff, IconUserCheck,
} from '@tabler/icons-react'
import { TableActions } from '@/components/ui/TableActions'
import type { DataTableColumn } from 'mantine-datatable'
import type { Usuario } from '@/types/api'
import { etiquetaRol } from '../constants/roles'
import { StatusBadge } from '@/components/ui'

type Handlers = {
  /**
   * Quien tiene la sesión. Sobre sí mismo el backend no deja desactivarse ni
   * darse permisos directos: esas acciones no se le ofrecen en su fila.
   */
  usuarioActualId?:      number
  onEdit:                (u: Usuario) => void
  onToggleActivo:        (u: Usuario) => void
  onRestablecerPassword: (u: Usuario) => void
  onPermisos:            (u: Usuario) => void
  onDesvincular:         (u: Usuario) => void
  onAsignarServidor:     (u: Usuario) => void
}

export const getUsuarioColumns = ({
  usuarioActualId,
  onEdit,
  onToggleActivo,
  onRestablecerPassword,
  onPermisos,
  onDesvincular,
  onAsignarServidor,
}: Handlers): DataTableColumn<Usuario>[] => [
  {
    accessor: 'servidor',
    title:    'Servidor',
    render: ({ nombre_completo, servidor, servidor_id }) => {
      if (!servidor_id) {
        return (
          <StatusBadge tone="danger" leftSection={<IconUserOff size={12} />}>
            SIN SERVIDOR
          </StatusBadge>
        )
      }

      return (
        <Stack gap={0}>
          <Text size="sm" fw={500}>
            {nombre_completo || servidor?.nombre || '—'}
          </Text>
          <Text size="xs" c="dimmed">
            CI: {servidor?.cedula ?? '—'}
          </Text>
        </Stack>
      )
    },
  },
  {
    accessor: 'unidad',
    title:    'Unidad administrativa',
    render: ({ servidor, servidor_id }) => {
      // Sin ficha la unidad no aplica —la columna «Servidor» ya lo dice—; con
      // ficha pero sin unidad sí falta un dato, y conviene que se note.
      if (!servidor_id) {
        return <Text size="sm" c="dimmed">—</Text>
      }

      return servidor?.unidad
        ? <Text size="sm">{servidor.unidad}</Text>
        : <Text size="sm" c="dimmed">Sin unidad</Text>
    },
  },
  {
    accessor: 'usuario_ti',
    title:    'Usuario TI',
    render: ({ usuario_ti, email, primer_login }) => (
      <Stack gap={2}>
        <Group gap={6} wrap="nowrap">
          <Text size="sm" ff="monospace">{usuario_ti ?? '—'}</Text>
          {primer_login && (
            <Tooltip
              label="Aún no ha cambiado la contraseña inicial (su cédula)"
              withArrow
            >
              <StatusBadge tone="warning" size="xs">
                clave inicial
              </StatusBadge>
            </Tooltip>
          )}
        </Group>
        <Text size="xs" c="dimmed">{email}</Text>
      </Stack>
    ),
  },
  {
    accessor: 'roles',
    title:    'Rol(es)',
    render: ({ roles }) => (
      <Group gap={4} wrap="wrap">
        {(roles ?? []).map(r => (
          <StatusBadge key={r} size="xs">
            {etiquetaRol(r)}
          </StatusBadge>
        ))}
      </Group>
    ),
  },
  {
    accessor: 'activo',
    title:    'Estado',
    width:    90,
    render: (usuario) => {
      const sinServidor = !usuario.servidor_id
      const esPropio = usuario.id === usuarioActualId
      return (
        <Tooltip
          label={
            esPropio
              ? 'No puede desactivar su propio usuario'
              : sinServidor
                ? 'Vincule un servidor para poder activarlo'
                : usuario.activo ? 'Desactivar acceso' : 'Activar acceso'
          }
          withArrow
        >
          {/* Tooltip necesita un elemento que acepte ref incluso deshabilitado. */}
          <div style={{ display: 'inline-flex' }}>
            <Switch
              checked={!!usuario.activo}
              onChange={() => onToggleActivo(usuario)}
              disabled={sinServidor || esPropio}
              size="sm"
              aria-label={usuario.activo ? 'Desactivar usuario' : 'Activar usuario'}
            />
          </div>
        </Tooltip>
      )
    },
  },
  {
    accessor: 'acciones',
    title:    '',
    width:    50,
    render: (usuario) => (
      <TableActions actions={[
        {
          label:   'Editar usuario',
          icon:    <IconEdit size={14} />,
          onClick: () => onEdit(usuario),
        },
        {
          label:   'Asignar permisos',
          icon:    <IconShieldCheck size={14} />,
          onClick: () => onPermisos(usuario),
          // Sus propios permisos se los da otro administrador.
          hidden:  usuario.id === usuarioActualId,
        },
        {
          label:   'Restablecer contraseña',
          icon:    <IconKey size={14} />,
          onClick: () => onRestablecerPassword(usuario),
          // El backend la restablece a la cédula del servidor: sin ficha
          // vinculada no hay a qué restablecerla.
          hidden:  !usuario.servidor_id,
        },
        {
          label:   'Asignar servidor',
          icon:    <IconUserCheck size={14} />,
          onClick: () => onAsignarServidor(usuario),
          hidden:  !!usuario.servidor_id,
        },
        {
          label:   'Desvincular servidor',
          icon:    <IconUserOff size={14} />,
          color: 'red',
          onClick: () => onDesvincular(usuario),
          hidden:  !usuario.servidor_id,
        },
      ]} />
    ),
  },
]
