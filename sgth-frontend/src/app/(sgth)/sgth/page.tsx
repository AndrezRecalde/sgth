import type { Metadata } from 'next'
import { SgthHomeView } from './SgthHomeView'

export const metadata: Metadata = {
  title: 'Talento Humano',
  description: 'Lo que espera a Talento Humano hoy y lo que vence en los próximos 30 días',
}

/**
 * El Inicio de Talento Humano (docs/diseno-inicio-talento-humano.md). Quien
 * no tiene ninguno de sus bloques no lo ve en el menú, y el shell lo lleva a
 * su primera pantalla (`inicioDelSubsistema`).
 */
export default function SgthHomePage() {
  return <SgthHomeView />
}
