import type { Metadata } from 'next'
import { FamiliaYCondicionView } from '@/features/expediente/components/FamiliaYCondicionView'

export const metadata: Metadata = {
  title: 'Familia y condición',
  description: 'La identificación, el contacto, las cargas familiares y la condición de un servidor, sin el resto del expediente',
}

interface Props {
  /** `?servidor=` abre la pantalla con ese servidor: el enlace de «Cargas por validar». */
  searchParams: Promise<{ servidor?: string }>
}

export default async function FamiliaYCondicionPage({ searchParams }: Props) {
  const { servidor } = await searchParams
  const servidorId = Number(servidor)

  return <FamiliaYCondicionView servidorId={Number.isInteger(servidorId) && servidorId > 0 ? servidorId : null} />
}
