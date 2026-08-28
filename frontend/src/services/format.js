/**
 * Formatage monétaire : les montants transitent en entiers (le FCFA n'a pas de centimes).
 */
export function formatMoney(amount, currency = 'FCFA') {
  const value = Number(amount || 0)
  return `${value.toLocaleString('fr-FR')} ${currency}`
}

export function formatDate(value, withTime = false) {
  if (!value) return '—'
  const date = new Date(value)
  return date.toLocaleDateString('fr-FR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
  })
}

/**
 * Extrait un message lisible d'une erreur axios (message global ou 1re erreur de validation).
 */
export function errorMessage(err, fallback = 'Une erreur est survenue.') {
  const data = err?.response?.data
  if (!data) return err?.message || fallback
  if (data.errors) {
    const first = Object.values(data.errors)[0]
    if (Array.isArray(first) && first[0]) return first[0]
  }
  return data.message || fallback
}

export const statusLabels = {
  draft: 'Brouillon',
  published: 'Publié',
  cancelled: 'Annulé',
  pending: 'En attente',
  paid: 'Payée',
  failed: 'Échouée',
  approved: 'Validée',
  rejected: 'Refusée',
}

export const statusClasses = {
  draft: 'bg-neutral-100 text-neutral-600',
  published: 'bg-green-100 text-green-700',
  cancelled: 'bg-red-100 text-red-700',
  pending: 'bg-amber-100 text-amber-700',
  paid: 'bg-green-100 text-green-700',
  failed: 'bg-red-100 text-red-700',
  approved: 'bg-blue-100 text-blue-700',
  rejected: 'bg-red-100 text-red-700',
}
