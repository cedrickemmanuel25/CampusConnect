import admin from '@/assets/auth/espaces/admin.jpg'
import central from '@/assets/auth/espaces/central.jpg'
import company from '@/assets/auth/espaces/company.jpg'
import student from '@/assets/auth/espaces/student.jpg'
import teacher from '@/assets/auth/espaces/teacher.jpg'
import type { AuthContext } from '@/services/api/auth'

/**
 * Présentation d'un espace autorisé sur les cartes « Access / Contexte / Web » (ACC-06).
 *
 * Les cinq photos de la maquette (Figma 74:2654, portraits fictifs) sont associées au type d'espace :
 * étudiant, enseignant, autres rôles locaux (administration d'établissement), central, entreprise.
 * Le serveur ne fournit pas de campus : la ligne « Périmètre » n'est affichée que pour les espaces centraux
 * et entreprise, avec les libellés de la maquette (docs/setup/KNOWN_ISSUES.md §F).
 */
export interface SpaceView {
  id: string
  role: string
  organization: string
  perimeter: string | null
  photo: string
}

export function toSpaceView(context: AuthContext): SpaceView {
  const organization = context.label.split(' — ')[0] || context.label
  let photo = admin
  let perimeter: string | null = null
  if (context.scope === 'central') {
    photo = central
    perimeter = 'Périmètre central · Web'
  } else if (context.scope === 'company') {
    photo = company
    perimeter = 'Entreprise · Web'
  } else if (context.role.code === 'student') {
    photo = student
  } else if (context.role.code === 'teacher') {
    photo = teacher
  }
  return { id: context.context_id, role: context.role.label, organization, perimeter, photo }
}
