'use client'

import { Button, Select, TextInput } from '@mantine/core'
import { IconSearch } from '@tabler/icons-react'
import { Toolbar } from '@/components/ui'
import { useContainedInput } from '@/hooks/useContainedInput'
import { useTodasUnidades } from '../hooks/useUnidades'

interface Props {
  busqueda: string
  unidadId: string | null
  onBusqueda: (value: string) => void
  onUnidad: (value: string | null) => void
  onLimpiar: () => void
}

/**
 * Los filtros del directorio telefónico, del Portal y de TIC, con la barra
 * común (`Toolbar`). Antes tenía la suya: otra altura, una X sin texto y un
 * buscador que no se vaciaba al limpiar, porque no estaba controlado (prueba
 * funcional de Tecnologías).
 */
export function DirectorioToolbar({ busqueda, unidadId, onBusqueda, onUnidad, onLimpiar }: Props) {
  // `todas` y no el listado de Estructura: ese pide `ver-estructura`, que no
  // tienen ni el personal del Portal ni TIC, y pagina de 15 en 15, así que el
  // filtro solo ofrecía las primeras quince direcciones.
  const { data: unidades = [] } = useTodasUnidades({ nivel: 2 })
  const compacto = useContainedInput('sm')
  const hayFiltros = busqueda !== '' || unidadId !== null

  return (
    <Toolbar actions={hayFiltros ? <Button variant="subtle" onClick={onLimpiar}>Quitar los filtros</Button> : undefined}>
      <TextInput
        label="Buscar"
        placeholder="Responsable, extensión o unidad"
        leftSection={<IconSearch size={14} />}
        value={busqueda}
        onChange={(e) => onBusqueda(e.currentTarget.value)}
        {...compacto}
      />
      <Select
        label="Unidad"
        placeholder="Todas las unidades"
        data={unidades.map((u) => ({ value: String(u.id), label: u.nombre ?? `Unidad ${u.id}` }))}
        searchable
        clearable
        value={unidadId}
        onChange={onUnidad}
        {...compacto}
      />
    </Toolbar>
  )
}
