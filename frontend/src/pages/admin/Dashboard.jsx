import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../services/api'
import { useAuth } from '../../context/AuthContext.jsx'
import { formatMoney } from '../../services/format'

function StatCard({ label, value, accent = false, hint }) {
  return (
    <div className="rounded-2xl border border-neutral-200 bg-white p-5">
      <p className="text-sm text-neutral-500">{label}</p>
      <p className={`mt-1 font-display text-2xl font-bold ${accent ? 'text-accent' : 'text-ink'}`}>{value}</p>
      {hint && <p className="mt-1 text-xs text-neutral-400">{hint}</p>}
    </div>
  )
}

export default function Dashboard() {
  const { user, isArtist, isSuperAdmin } = useAuth()
  const [stats, setStats] = useState(null)
  const [overview, setOverview] = useState(null)

  useEffect(() => {
    api.get('/admin/dashboard').then((res) => setStats(res.data))
    if (isSuperAdmin) {
      api.get('/admin/super/overview').then((res) => setOverview(res.data))
    }
  }, [isSuperAdmin])

  if (!stats) return <p className="text-neutral-400">Chargement…</p>

  return (
    <div>
      <h1 className="font-display text-2xl font-bold">
        Tableau de bord
        {isArtist && <span className="ml-2 text-base font-normal text-neutral-400">— {user?.display_name}</span>}
      </h1>

      {/* Portefeuille de l'artiste, mis en avant */}
      {isArtist && stats.wallet && (
        <div className="mt-6 rounded-2xl bg-ink p-6 text-white">
          <div className="flex flex-wrap items-end justify-between gap-4">
            <div>
              <p className="text-xs uppercase tracking-wide text-white/50">Solde disponible</p>
              <p className="font-display text-4xl font-bold">{formatMoney(stats.wallet.balance)}</p>
              <p className="mt-1 text-xs text-white/60">
                Commission plateforme : {stats.wallet.commission_rate} % · Retrait en cours :{' '}
                {formatMoney(stats.wallet.pending_balance)}
              </p>
            </div>
            <Link
              to="/admin/portefeuille"
              className="rounded-full bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent/90"
            >
              Gérer mon portefeuille
            </Link>
          </div>
          <div className="mt-5 grid grid-cols-2 gap-4 border-t border-white/10 pt-4 text-sm">
            <div>
              <p className="text-white/50">Total gagné</p>
              <p className="font-medium">{formatMoney(stats.wallet.total_earned)}</p>
            </div>
            <div>
              <p className="text-white/50">Total retiré</p>
              <p className="font-medium">{formatMoney(stats.wallet.total_withdrawn)}</p>
            </div>
          </div>
        </div>
      )}

      {/* Vue plateforme du superadmin */}
      {isSuperAdmin && overview && (
        <div className="mt-6 grid gap-4 lg:grid-cols-4">
          <StatCard
            label="Artistes"
            value={overview.artists.total}
            hint={`${overview.artists.active} actif(s)`}
          />
          <StatCard
            label="Encaissé (brut)"
            value={formatMoney(overview.money.gross_revenue)}
            accent
          />
          <StatCard
            label="Part des artistes"
            value={formatMoney(overview.money.artist_earnings)}
            hint={`Commission plateforme : ${formatMoney(overview.money.platform_commission)}`}
          />
          <StatCard
            label="Retraits à traiter"
            value={overview.withdrawals.pending}
            hint={formatMoney(overview.withdrawals.pending_amount)}
          />
        </div>
      )}

      <div className="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard label="Événements" value={stats.total_events} hint={`${stats.published_events} publié(s)`} />
        <StatCard label="Billets vendus" value={stats.tickets_sold} />
        <StatCard label="Billets scannés" value={stats.tickets_checked_in} />
        <StatCard label="Commandes en attente" value={stats.orders_pending} />
      </div>

      {!isArtist && (
        <div className="mt-4 rounded-2xl border border-neutral-200 bg-white p-5">
          <p className="text-sm text-neutral-500">Chiffre d&apos;affaires encaissé</p>
          <p className="mt-1 font-display text-3xl font-bold text-accent">{formatMoney(stats.revenue)}</p>
        </div>
      )}

      {/* Ventes par événement */}
      {stats.sales_by_event?.length > 0 && (
        <div className="mt-6">
          <h2 className="font-display text-lg font-semibold">Ventes par événement</h2>
          <div className="mt-3 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
            <table className="w-full text-sm">
              <thead className="bg-neutral-50 text-left text-neutral-500">
                <tr>
                  <th className="px-4 py-2">Événement</th>
                  <th className="px-4 py-2">Commandes</th>
                  <th className="px-4 py-2">Billets</th>
                  <th className="px-4 py-2">Recette</th>
                </tr>
              </thead>
              <tbody>
                {stats.sales_by_event.map((row) => (
                  <tr key={row.event_id} className="border-t border-neutral-100">
                    <td className="px-4 py-2">{row.event}</td>
                    <td className="px-4 py-2">{row.orders}</td>
                    <td className="px-4 py-2">{row.tickets}</td>
                    <td className="px-4 py-2 font-medium">{formatMoney(row.revenue)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Classement des artistes, réservé au superadmin */}
      {isSuperAdmin && overview?.top_artists?.length > 0 && (
        <div className="mt-6">
          <h2 className="font-display text-lg font-semibold">Artistes par chiffre d&apos;affaires</h2>
          <div className="mt-3 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
            <table className="w-full text-sm">
              <thead className="bg-neutral-50 text-left text-neutral-500">
                <tr>
                  <th className="px-4 py-2">Artiste</th>
                  <th className="px-4 py-2">Billets</th>
                  <th className="px-4 py-2">Encaissé</th>
                  <th className="px-4 py-2">Solde actuel</th>
                  <th className="px-4 py-2" />
                </tr>
              </thead>
              <tbody>
                {overview.top_artists.map((artist) => (
                  <tr key={artist.id} className="border-t border-neutral-100">
                    <td className="px-4 py-2 font-medium">{artist.name}</td>
                    <td className="px-4 py-2">{artist.tickets}</td>
                    <td className="px-4 py-2">{formatMoney(artist.gross_revenue)}</td>
                    <td className="px-4 py-2 font-medium text-accent">{formatMoney(artist.balance)}</td>
                    <td className="px-4 py-2 text-right">
                      <Link to={`/admin/artistes/${artist.id}`} className="text-xs text-neutral-500 hover:underline">
                        Détail
                      </Link>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      <div className="mt-6">
        <h2 className="font-display text-lg font-semibold">Dernières commandes payées</h2>
        <div className="mt-3 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
          <table className="w-full text-sm">
            <thead className="bg-neutral-50 text-left text-neutral-500">
              <tr>
                <th className="px-4 py-2">Référence</th>
                <th className="px-4 py-2">Événement</th>
                <th className="px-4 py-2">Client</th>
                <th className="px-4 py-2">Montant</th>
              </tr>
            </thead>
            <tbody>
              {stats.recent_orders.map((o) => (
                <tr key={o.id} className="border-t border-neutral-100">
                  <td className="px-4 py-2 font-mono text-xs">{o.order_ref}</td>
                  <td className="px-4 py-2">{o.event?.title}</td>
                  <td className="px-4 py-2">{o.buyer_name}</td>
                  <td className="px-4 py-2">{formatMoney(o.total_amount)}</td>
                </tr>
              ))}
              {stats.recent_orders.length === 0 && (
                <tr>
                  <td colSpan={4} className="px-4 py-6 text-center text-neutral-400">
                    Aucune commande payée pour le moment.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}
