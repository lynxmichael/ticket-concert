import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { useAuth } from '../../context/AuthContext.jsx'
import { formatMoney } from '../../services/format'

const roleLabels = {
  superadmin: 'Super administrateur',
  artist: 'Artiste',
  staff: 'Agent de contrôle',
}

export default function AdminLayout() {
  const { user, logout, isSuperAdmin, isArtist } = useAuth()
  const navigate = useNavigate()

  async function handleLogout() {
    await logout()
    navigate('/admin/login')
  }

  const isAgent = user?.role === 'staff'

  // Le superadmin encaisse les commissions : il a donc lui aussi un
  // portefeuille, et l'entrée de menu qui va avec.
  const hasWallet = isArtist || isSuperAdmin

  // Un agent de contrôle ne voit que le scanner. Ce n'est pas qu'une question
  // d'affichage : les routes correspondantes lui sont fermées côté serveur.
  // Le menu reflète simplement ce qu'il peut réellement atteindre.
  const links = isAgent
    ? [{ to: '/admin/scanner', label: 'Scanner (check-in)' }]
    : [
        { to: '/admin', label: 'Tableau de bord', end: true },
        ...(isSuperAdmin
          ? [
              { to: '/admin/artistes', label: 'Artistes' },
              { to: '/admin/retraits', label: 'Retraits' },
            ]
          : []),
        ...(hasWallet
          ? [{ to: '/admin/portefeuille', label: isSuperAdmin ? 'Portefeuille plateforme' : 'Mon portefeuille' }]
          : []),
        { to: '/admin/events', label: 'Événements' },
        { to: '/admin/orders', label: 'Commandes' },
        ...(isArtist ? [{ to: '/admin/agents', label: 'Agents de contrôle' }] : []),
        { to: '/admin/scanner', label: 'Scanner (check-in)' },
      ]

  return (
    <div className="min-h-screen bg-neutral-50 lg:flex">
      <aside className="lg:w-60 border-b lg:border-b-0 lg:border-r border-neutral-200 bg-white">
        <div className="px-5 py-5">
          <p className="font-display font-bold">🎟️ Billetterie</p>
          <p className="mt-1 text-sm font-medium text-neutral-700">
            {user?.display_name || user?.name}
          </p>
          <p className="text-xs text-neutral-400">{roleLabels[user?.role] || user?.role}</p>

          {isAgent && user?.works_for && (
            <p className="mt-2 rounded-lg bg-neutral-100 px-3 py-2 text-xs text-neutral-600">
              Contrôle pour <span className="font-medium">{user.works_for}</span>
            </p>
          )}

          {hasWallet && user?.wallet && (
            <div className="mt-3 rounded-xl bg-ink px-3 py-2">
              <p className="text-[10px] uppercase tracking-wide text-white/50">
                {user.wallet.kind === 'platform' ? 'Commissions disponibles' : 'Solde disponible'}
              </p>
              <p className="font-display text-sm font-bold text-white">
                {formatMoney(user.wallet.balance)}
              </p>
              {user.wallet.pending_balance > 0 && (
                <p className="text-[10px] text-white/40">
                  {formatMoney(user.wallet.pending_balance)} en cours de retrait
                </p>
              )}
            </div>
          )}
        </div>

        <nav className="flex gap-1 overflow-x-auto px-3 pb-3 lg:flex-col lg:overflow-visible">
          {links.map((link) => (
            <NavLink
              key={link.to}
              to={link.to}
              end={link.end}
              className={({ isActive }) =>
                `rounded-lg px-3 py-2 text-sm whitespace-nowrap ${
                  isActive ? 'bg-ink text-white' : 'text-neutral-600 hover:bg-neutral-100'
                }`
              }
            >
              {link.label}
            </NavLink>
          ))}
          <button
            onClick={handleLogout}
            className="mt-2 rounded-lg px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50"
          >
            Déconnexion
          </button>
        </nav>
      </aside>

      <main className="flex-1 p-6">
        <Outlet />
      </main>
    </div>
  )
}
