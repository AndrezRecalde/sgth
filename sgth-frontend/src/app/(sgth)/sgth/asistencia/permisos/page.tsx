import type { Metadata } from 'next'
import { PermisosView } from './PermisosView'

export const metadata: Metadata = {
  title: 'Permisos',
  description: 'Solicitudes de permiso del personal del GAD Provincial de Esmeraldas',
}

interface Props {
  /** `?pestana=certificados` abre los certificados médicos (el Inicio de Talento Humano). */
  searchParams: Promise<{ pestana?: string }>
}

export default async function PermisosPage({ searchParams }: Props) {
  const { pestana } = await searchParams

  // La clave vuelve a montar la vista si la URL cambia estando en ella: el
  // menú lleva a la viñeta de permisos.
  return <PermisosView key={pestana ?? ''} pestana={pestana} />
}
