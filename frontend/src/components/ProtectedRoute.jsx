import { Navigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext.jsx'

/**
 * roles : liste facultative de rôles autorisés. Absente = tout compte connecté.
 */
export default function ProtectedRoute({ children, roles }) {
  const { user, loading } = useAuth()

  if (loading) {
    return <div className="flex h-screen items-center justify-center text-neutral-400">Chargement…</div>
  }

  if (!user) {
    return <Navigate to="/admin/login" replace />
  }

  if (roles && !roles.includes(user.role)) {
    return (
      <div className="flex min-h-[60vh] flex-col items-center justify-center text-center">
        <p className="font-display text-lg font-semibold">Accès refusé</p>
        <p className="mt-2 max-w-sm text-sm text-neutral-500">
          Cette section est réservée à un autre type de compte.
        </p>
      </div>
    )
  }

  return children
}
