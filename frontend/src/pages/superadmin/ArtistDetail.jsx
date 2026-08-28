import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api from '../../services/api'
import LineChart from '../../components/admin/LineChart.jsx'
import { errorMessage, formatDate, formatMoney, statusClasses, statusLabels } from '../../services/format'

const typeLabels = {
  sale: 'Vente',
  withdrawal: 'Retrait demandé',
  withdrawal_refund: 'Retrait refusé (recrédité)',
  refund: 'Remboursement',
  adjustment: 'Ajustement',
}

export default function ArtistDetail() {
  const { id } = useParams()
  const [artist, setArtist] = useState(null)
  const [edit, setEdit] = useState(null)
  const [adjust, setAdjust] = useState({ amount: '', description: '' })
  const [error, setError] = useState(null)
  const [notice, setNotice] = useState(null)

  const load = useCallback(() => {
    api
      .get(`/admin/super/artists/${id}`)
      .then((res) => {
        setArtist(res.data)
        setEdit({
          name: res.data.name,
          stage_name: res.data.stage_name || '',
          email: res.data.email,
          phone: res.data.phone || '',
          commission_rate: res.data.commission_rate,
          password: '',
        })
      })
      .catch((err) => setError(errorMessage(err, 'Artiste introuvable.')))
  }, [id])

  useEffect(load, [load])

  async function handleSave(e) {
    e.preventDefault()
    setError(null)
    setNotice(null)
    try {
      const payload = { ...edit, commission_rate: Number(edit.commission_rate) }
      if (!payload.password) delete payload.password
      await api.put(`/admin/super/artists/${id}`, payload)
      setNotice('Profil mis à jour.')
      load()
    } catch (err) {
      setError(errorMessage(err, 'Enregistrement impossible.'))
    }
  }

  async function handleAdjust(e) {
    e.preventDefault()
    setError(null)
    setNotice(null)
    try {
      await api.post(`/admin/super/artists/${id}/wallet-adjustment`, {
        amount: Number(adjust.amount),
        description: adjust.description,
      })
      setAdjust({ amount: '', description: '' })
      setNotice('Solde ajusté.')
      load()
    } catch (err) {
      setError(errorMessage(err, 'Ajustement impossible.'))
    }
  }

  if (error && !artist) return <p className="text-red-600">{error}</p>
  if (!artist) return <p className="text-neutral-400">Chargement…</p>

  const chartData = artist.history.map((d) => ({ date: d.date, value: d.balance }))

  return (
    <div className="max-w-4xl">
      <Link to="/admin/artistes" className="text-sm text-neutral-500 hover:underline">
        ← Tous les artistes
      </Link>

      <div className="mt-2 flex flex-wrap items-center gap-3">
        <h1 className="font-display text-2xl font-bold">{artist.display_name}</h1>
        <span
          className={`rounded-full px-2 py-0.5 text-xs ${
            artist.is_active ? 'bg-green-100 text-green-700' : 'bg-neutral-200 text-neutral-600'
          }`}
        >
          {artist.is_active ? 'Actif' : 'Suspendu'}
        </span>
      </div>
      <p className="text-sm text-neutral-500">
        {artist.email} {artist.phone && `· ${artist.phone}`}
      </p>

      {notice && <p className="mt-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700">{notice}</p>}
      {error && <p className="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}

      <div className="mt-6 grid gap-4 sm:grid-cols-4">
        <div className="rounded-2xl bg-ink p-4 text-white">
          <p className="text-xs text-white/50">Solde disponible</p>
          <p className="font-display text-xl font-bold">{formatMoney(artist.wallet.balance)}</p>
        </div>
        <div className="rounded-2xl border border-neutral-200 bg-white p-4">
          <p className="text-xs text-neutral-500">Retrait en cours</p>
          <p className="font-display text-xl font-bold">{formatMoney(artist.wallet.pending_balance)}</p>
        </div>
        <div className="rounded-2xl border border-neutral-200 bg-white p-4">
          <p className="text-xs text-neutral-500">Total gagné</p>
          <p className="font-display text-xl font-bold">{formatMoney(artist.wallet.total_earned)}</p>
        </div>
        <div className="rounded-2xl border border-neutral-200 bg-white p-4">
          <p className="text-xs text-neutral-500">Total retiré</p>
          <p className="font-display text-xl font-bold">{formatMoney(artist.wallet.total_withdrawn)}</p>
        </div>
      </div>

      <div className="mt-4 grid gap-4 sm:grid-cols-3">
        <div className="rounded-2xl border border-neutral-200 bg-white p-4">
          <p className="text-xs text-neutral-500">Billets vendus</p>
          <p className="font-display text-xl font-bold">{artist.sales.tickets_sold}</p>
          <p className="text-xs text-neutral-400">{artist.sales.tickets_used} scanné(s) à l&apos;entrée</p>
        </div>
        <div className="rounded-2xl border border-neutral-200 bg-white p-4">
          <p className="text-xs text-neutral-500">Encaissé (brut)</p>
          <p className="font-display text-xl font-bold">{formatMoney(artist.sales.gross_revenue)}</p>
        </div>
        <div className="rounded-2xl border border-neutral-200 bg-white p-4">
          <p className="text-xs text-neutral-500">Commission plateforme</p>
          <p className="font-display text-xl font-bold">{artist.commission_rate} %</p>
        </div>
      </div>

      <div className="mt-6 rounded-2xl border border-neutral-200 bg-white p-5">
        <LineChart data={chartData} label="Évolution du solde (30 derniers jours)" />
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <form onSubmit={handleSave} className="rounded-2xl border border-neutral-200 bg-white p-5">
          <h2 className="font-display font-semibold">Profil</h2>
          <div className="mt-4 space-y-3">
            <div>
              <label className="text-xs text-neutral-500">Nom complet</label>
              <input
                value={edit.name}
                onChange={(e) => setEdit({ ...edit, name: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="text-xs text-neutral-500">Nom de scène</label>
              <input
                value={edit.stage_name}
                onChange={(e) => setEdit({ ...edit, stage_name: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="text-xs text-neutral-500">Email</label>
              <input
                type="email"
                value={edit.email}
                onChange={(e) => setEdit({ ...edit, email: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="text-xs text-neutral-500">Téléphone</label>
              <input
                value={edit.phone}
                onChange={(e) => setEdit({ ...edit, phone: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"
              />
            </div>
            <div>
              <label className="text-xs text-neutral-500">Commission (%)</label>
              <input
                type="number"
                min={0}
                max={100}
                value={edit.commission_rate}
                onChange={(e) => setEdit({ ...edit, commission_rate: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"
              />
              <p className="mt-1 text-xs text-neutral-400">
                S&apos;applique aux ventes à venir ; les ventes déjà créditées ne changent pas.
              </p>
            </div>
            <div>
              <label className="text-xs text-neutral-500">Nouveau mot de passe</label>
              <input
                value={edit.password}
                onChange={(e) => setEdit({ ...edit, password: e.target.value })}
                placeholder="laisser vide pour ne pas changer"
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2 font-mono text-sm"
              />
            </div>
          </div>
          <button type="submit" className="mt-4 rounded-full bg-ink px-5 py-2 text-sm font-medium text-white">
            Enregistrer
          </button>
        </form>

        <div>
          <form onSubmit={handleAdjust} className="rounded-2xl border border-neutral-200 bg-white p-5">
            <h2 className="font-display font-semibold">Ajuster le solde</h2>
            <p className="mt-1 text-xs text-neutral-500">
              Montant positif pour créditer, négatif pour débiter. Chaque ajustement est tracé.
            </p>
            <div className="mt-3 space-y-3">
              <input
                required
                type="number"
                value={adjust.amount}
                onChange={(e) => setAdjust({ ...adjust, amount: e.target.value })}
                placeholder="Ex : 50000 ou -25000"
                className="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"
              />
              <input
                required
                value={adjust.description}
                onChange={(e) => setAdjust({ ...adjust, description: e.target.value })}
                placeholder="Motif (obligatoire)"
                className="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm"
              />
            </div>
            <button type="submit" className="mt-3 rounded-full bg-accent px-5 py-2 text-sm font-medium text-white">
              Appliquer
            </button>
          </form>

          <div className="mt-4 rounded-2xl border border-neutral-200 bg-white p-5">
            <h2 className="font-display font-semibold">Ses événements</h2>
            <ul className="mt-3 space-y-2">
              {artist.events.map((ev) => (
                <li key={ev.id} className="flex items-center justify-between text-sm">
                  <Link to={`/admin/events/${ev.id}`} className="hover:underline">
                    {ev.title}
                    <span className="block text-xs text-neutral-400">{formatDate(ev.event_date)}</span>
                  </Link>
                  <span className={`rounded-full px-2 py-0.5 text-xs ${statusClasses[ev.status] || ''}`}>
                    {statusLabels[ev.status]}
                  </span>
                </li>
              ))}
              {artist.events.length === 0 && <li className="text-sm text-neutral-400">Aucun événement.</li>}
            </ul>
          </div>
        </div>
      </div>

      <div className="mt-6">
        <h2 className="font-display text-lg font-semibold">Derniers mouvements</h2>
        <div className="mt-3 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
          <table className="w-full text-sm">
            <thead className="bg-neutral-50 text-left text-neutral-500">
              <tr>
                <th className="px-4 py-2">Date</th>
                <th className="px-4 py-2">Opération</th>
                <th className="px-4 py-2 text-right">Montant</th>
                <th className="px-4 py-2 text-right">Solde après</th>
              </tr>
            </thead>
            <tbody>
              {artist.recent_transactions.map((t) => (
                <tr key={t.id} className="border-t border-neutral-100">
                  <td className="px-4 py-2 whitespace-nowrap text-neutral-500">{formatDate(t.created_at, true)}</td>
                  <td className="px-4 py-2">
                    <span className="font-medium">{typeLabels[t.type] || t.type}</span>
                    <span className="block text-xs text-neutral-400">{t.description}</span>
                  </td>
                  <td
                    className={`px-4 py-2 text-right font-medium ${
                      t.direction === 'debit' ? 'text-red-600' : 'text-green-600'
                    }`}
                  >
                    {t.direction === 'debit' ? '−' : '+'} {formatMoney(t.amount)}
                  </td>
                  <td className="px-4 py-2 text-right text-neutral-500">{formatMoney(t.balance_after)}</td>
                </tr>
              ))}
              {artist.recent_transactions.length === 0 && (
                <tr>
                  <td colSpan={4} className="px-4 py-6 text-center text-neutral-400">
                    Aucun mouvement.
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
