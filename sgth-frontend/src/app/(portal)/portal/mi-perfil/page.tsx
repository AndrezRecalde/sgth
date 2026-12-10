import type { Metadata } from 'next'
import { MiPerfilView } from '@/features/portal/components/MiPerfilView'
import { esPestanaMiPerfil } from '@/features/portal/constants/miPerfil'

export const metadata: Metadata = {
  title: 'Mi perfil',
  description: 'La ficha del servidor, su formación académica, su cédula y su papeleta, y su hoja de vida en PDF',
}

interface Props {
  /** `?pestana=documentos` abre la de la cédula y la papeleta: es el enlace del aviso de la portada. */
  searchParams: Promise<{ pestana?: string }>
}

export default async function MiPerfilPage({ searchParams }: Props) {
  const { pestana } = await searchParams

  return <MiPerfilView pestana={esPestanaMiPerfil(pestana) ? pestana : undefined} />
}
