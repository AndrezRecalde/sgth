'use client'

import { TextInput, Select, Group, Stack, ActionIcon } from '@mantine/core'
import { IconX } from '@tabler/icons-react'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useMobileBreakpoint } from '@/hooks/useMobileBreakpoint'
import { useTodasUnidades } from '@/features/estructura/hooks/useUnidades'
import { useRoles } from '../hooks/useRoles'

interface Props {
  /**
   * Los cuatro controles son controlados por la vista. Con `Select` sin
   * `value`, «Limpiar filtros» vaciaba el estado y traía la lista completa,
   * pero el desplegable seguía mostrando el filtro anterior: la pantalla decía
   * «Inactivos» mientras listaba a todos.
   */
  search: string
  rol:    string | null
  estado: string | null
  unidad: string | null
  /** El retardo lo aplica la vista; aquí se propaga cada pulsación. */
  onSearch:       (v: string) => void
  onRolChange:    (v: string | null) => void
  onEstadoChange: (v: string | null) => void
  onUnidadChange: (v: string | null) => void
}

const ESTADOS = [
  { value: 'true',  label: 'Activos' },
  { value: 'false', label: 'Inactivos' },
]

export function UsuarioToolbar({
  search,
  rol,
  estado,
  unidad,
  onSearch,
  onRolChange,
  onEstadoChange,
  onUnidadChange,
}: Props) {
  const contained    = useContainedInput()
  const { isMobile } = useMobileBreakpoint()
  const { data: roles = [] } = useRoles()
  const { data: unidades = [] } = useTodasUnidades()

  const rolOptions = roles.map(r => ({ value: r.valor, label: r.etiqueta }))

  // Son 59 y con nombres largos, así que el desplegable va con búsqueda.
  const unidadOptions = unidades
    .map(u => ({ value: String(u.id), label: u.nombre ?? `Unidad ${u.id}` }))
    .sort((a, b) => a.label.localeCompare(b.label, 'es'))

  const fields = (
    <>
      <TextInput
        label="Buscar usuario"
        placeholder="Nombre, cédula, correo o usuario"
        value={search}
        onChange={(e) => onSearch(e.currentTarget.value)}
        rightSection={
          search ? (
            <ActionIcon
              size="sm"
              variant="subtle"
              aria-label="Limpiar búsqueda"
              onClick={() => onSearch('')}
            >
              <IconX size={12} />
            </ActionIcon>
          ) : null
        }
        {...contained}
        style={{ flex: 1 }}
      />
      <Select
        label="Rol"
        placeholder="Todos"
        data={rolOptions}
        value={rol}
        onChange={onRolChange}
        clearable
        searchable
        {...contained}
        style={{ minWidth: 200 }}
      />
      <Select
        label="Unidad administrativa"
        placeholder="Todas"
        data={unidadOptions}
        value={unidad}
        onChange={onUnidadChange}
        clearable
        searchable
        nothingFoundMessage="Sin coincidencias"
        {...contained}
        style={{ minWidth: 240 }}
      />
      <Select
        label="Estado"
        placeholder="Todos"
        data={ESTADOS}
        value={estado}
        onChange={onEstadoChange}
        clearable
        {...contained}
        style={{ minWidth: 140 }}
      />
    </>
  )

  return isMobile
    ? <Stack gap="sm" mb="md">{fields}</Stack>
    : <Group gap="sm" mb="md" align="flex-end">{fields}</Group>
}
