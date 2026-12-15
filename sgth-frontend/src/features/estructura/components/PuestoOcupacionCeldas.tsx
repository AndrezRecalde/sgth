import { Fragment } from 'react'
import { Text } from '@mantine/core'
import type { PuestoConRelaciones } from '@/types/api'
import { ocupantesPorModalidad } from '../utils/ocupantesPorModalidad'
import classes from './PuestoOcupacionCeldas.module.css'

/*
| Las celdas de ocupación de la tabla de puestos: cuántos lo ocupan y con qué
| modalidad, y cuántas plazas llenan (P9).
*/

/**
 * «Vacante», o cuántos lo ocupan por modalidad: «2 permanentes · 1 ocasional
 * en reemplazo». Los nombres no van en la tabla, sino en «Ver ocupantes»,
 * que repite este resumen.
 * Cada grupo no se parte, y el «·» va pegado al grupo anterior con un espacio
 * duro: la línea se corta solo después del separador, nunca antes.
 */
export function PuestoOcupantes({ puesto }: { puesto: PuestoConRelaciones }) {
  const grupos = ocupantesPorModalidad(puesto.ocupantes ?? [])

  if (!grupos.length) {
    return <Text size="sm" c="dimmed">{puesto.ocupado ? 'Reservado o por regir' : 'Vacante'}</Text>
  }

  return (
    <Text size="sm">
      {grupos.map((g, i) => (
        <Fragment key={g.clave}>
          {i > 0 && <>&nbsp;· </>}
          <span className={classes.grupo}>{g.texto}</span>
        </Fragment>
      ))}
    </Text>
  )
}

/** «2 de 5 ocupadas» en uno de plantilla; el de contrato no tiene plazas (P9). */
export function PuestoPlazas({ puesto: { tipo, plazas, plazas_ocupadas } }: { puesto: PuestoConRelaciones }) {
  if (tipo === 'contrato' || plazas == null) return <Text size="sm" c="dimmed">Sin plazas</Text>

  return <Text size="sm">{plazas_ocupadas ?? 0} de {plazas} ocupadas</Text>
}
