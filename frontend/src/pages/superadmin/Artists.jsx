import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../services/api'
import { errorMessage, formatMoney } from '../../services/format'

const emptyArtist = {
  name: '',
  stage_name: '',
  email: '',
  phone: '',
  password: '',
  commission_rate: 10,
  is_active: true,
}

export default function Artists() {
  const [artists, setArtists] = useState([])
  const [loading, setLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [showForm, setShowForm] = useState(false)
  const [form, setForm] = useState(emptyArtist)
  const [error, setError] = useState(null)
  const [notice, setNotice] = useState(null)
  const [saving, setSaving] = useState(false)

  const load = useCallback(() => {
    setLoading(true)
    api
      .get('/admin/super/artists', { params: { search: search || undefined } })
      .then((res) => setArtists(res.data))
      .finally(() => setLoading(false))
  }, [search])

  useEffect(load, [load])

  async function handleCreate(e) {
    e.preventDefault()
    setError(null)
    setNotice(null)
    setSaving(true)
    try {
      await api.post('/admin/super/artists', { ...form, commission_rate: Number(form.commission_rate) })
      setNotice(`Compte créé pour ${form.name}. Communiquez-lui son mot de passe.`)
      setForm(emptyArtist)
      setShowForm(false)
      load()
    } catch (err) {
      setError(errorMessage(err, 'Création impossible.'))
    } finally {
      setSaving(false)
    }
  }

  async function toggleActive(artist) {
    await api.put(`/admin/super/artists/${artist.id}`, { is_active: !artist.is_active })
    load()
  }

  const totals = artists.reduce(
    (acc, a) => ({
      balance: acc.balance + (a.wallet?.balance || 0),
      tickets: acc.tickets + (a.sales?.tickets_sold || 0),
      revenue: acc.revenue + (a.sales?.gross_revenue || 0),
    }),
    { balance: 0, tickets: 0, revenue: 0 }
  )

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="font-display text-2xl font-bold">Artistes</h1>
        <button
          onClick={() => setShowForm((v) => !v)}
          className="rounded-full bg-accent px-5 py-2 text-sm font-medium text-white hover:bg-accent/90"
        >
          {showForm ? 'Annuler' : '+ Nouvel artiste'}
        </button>
      </div>

      {notice && <p className="mt-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700">{notice}</p>}

      {showForm && (
        <form onSubmit={handleCreate} className="mt-4 rounded-2xl border border-neutral-200 bg-white p-6">
          <h2 className="font-display font-semibold">Créer un compte artiste</h2>
          <p className="mt-1 text-sm text-neutral-500">
            L&apos;artiste pourra se connecter au back-office, gérer ses événements et suivre son portefeuille.
          </p>

          <div className="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
              <label className="text-sm font-medium text-neutral-700">Nom complet</label>
              <input
                required
                value={form.name}
                onChange={(e) => setForm({ ...form, name: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
              />
            </div>
            <div>
              <label className="text-sm font-medium text-neutral-700">Nom de scène</label>
              <input
                value={form.stage_name}
                onChange={(e) => setForm({ ...form, stage_name: e.target.value })}
                placeholder="Affiché sur les billets"
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
              />
            </div>
            <div>
              <label className="text-sm font-medium text-neutral-700">Email (identifiant)</label>
              <input
                required
                type="email"
                value={form.email}
                onChange={(e) => setForm({ ...form, email: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
              />
            </div>
            <div>
              <label className="text-sm font-medium text-neutral-700">Téléphone (mobile money)</label>
              <input
                value={form.phone}
                onChange={(e) => setForm({ ...form, phone: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
              />
            </div>
            <div>
              <label className="text-sm font-medium text-neutral-700">Mot de passe provisoire</label>
              <input
                required
                minLength={8}
                value={form.password}
                onChange={(e) => setForm({ ...form, password: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2 font-mono text-sm"
              />
              <p className="mt-1 text-xs text-neutral-400">8 caractères minimum.</p>
            </div>
            <div>
              <label className="text-sm font-medium text-neutral-700">Commission plateforme (%)</label>
              <input
                required
                type="number"
                min={0}
                max={100}
                value={form.commission_rate}
                onChange={(e) => setForm({ ...form, commission_rate: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
              />
              <p className="mt-1 text-xs text-neutral-400">
                Retenue sur chaque vente ; le reste va au portefeuille de l&apos;artiste.
              </p>
            </div>
          </div>

          {error && <p className="mt-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}

          <button
            type="submit"
            disabled={saving}
            className="mt-4 rounded-full bg-ink px-6 py-2.5 text-sm font-medium text-white disabled:opacity-50"
          >
            {saving ? 'Création…' : 'Créer le compte'}
          </button>
        </form>
      )}

      <div className="mt-6 grid grid-cols-3 gap-4">
        <div className="rounded-2xl border border-neutral-200 bg-white p-4">
          <p className="text-xs text-neutral-500">Soldes cumulés</p>
          <p className="mt-1 font-display text-xl font-bold text-accent">{formatMoney(totals.balance)}</p>
        </div>
        <div className="rounded-2xl border border-neutral-200 bg-white p-4">
          <p className="text-xs text-neutral-500">Billets vendus</p>
          <p className="mt-1 font-display text-xl font-bold">{totals.tickets}</p>
        </div>
        <div className="rounded-2xl border border-neutral-200 bg-white p-4">
          <p className="text-xs text-neutral-500">Encaissé (brut)</p>
          <p className="mt-1 font-display text-xl font-bold">{formatMoney(totals.revenue)}</p>
        </div>
      </div>

      <input
        value={search}
        onChange={(e) => setSearch(e.target.value)}
        placeholder="Rechercher un artiste…"
        className="mt-6 w-64 rounded-lg border border-neutral-300 px-3 py-2 text-sm"
      />

      {loading && <p className="mt-4 text-neutral-400">Chargement…</p>}

      <div className="mt-4 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
        <table className="w-full text-sm">
          <thead className="bg-neutral-50 text-left text-neutral-500">
            <tr>
              <th className="px-4 py-2">Artiste</th>
              <th className="px-4 py-2">Événements</th>
              <th className="px-4 py-2">Billets</th>
              <th className="px-4 py-2">Encaissé</th>
              <th className="px-4 py-2">Solde</th>
              <th className="px-4 py-2">Comm.</th>
              <th className="px-4 py-2">Statut</th>
              <th className="px-4 py-2" />
            </tr>
          </thead>
          <tbody>
            {artists.map((a) => (
              <tr key={a.id} className="border-t border-neutral-100">
                <td className="px-4 py-2">
                  <span className="font-medium">{a.display_name}</span>
                  <span className="block text-xs text-neutral-400">{a.email}</span>
                </td>
                <td className="px-4 py-2">{a.events_count}</td>
                <td className="px-4 py-2">
                  {a.sales.tickets_sold}
                  <span className="block text-xs text-neutral-400">{a.sales.tickets_used} scanné(s)</span>
                </td>
                <td className="px-4 py-2">{formatMoney(a.sales.gross_revenue)}</td>
                <td className="px-4 py-2 font-medium text-accent">
                  {formatMoney(a.wallet.balance)}
                  {a.wallet.pending_balance > 0 && (
                    <span className="block text-xs text-neutral-400">
                      +{formatMoney(a.wallet.pending_balance)} en retrait
                    </span>
                  )}
                </td>
                <td className="px-4 py-2">{a.commission_rate} %</td>
                <td className="px-4 py-2">
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs ${
                      a.is_active ? 'bg-green-100 text-green-700' : 'bg-neutral-200 text-neutral-600'
                    }`}
                  >
                    {a.is_active ? 'Actif' : 'Suspendu'}
                  </span>
                </td>
                <td className="px-4 py-2 text-right whitespace-nowrap">
                  <Link to={`/admin/artistes/${a.id}`} className="text-xs text-neutral-600 hover:underline">
                    Détail
                  </Link>
                  <button
                    onClick={() => toggleActive(a)}
                    className="ml-3 text-xs text-neutral-500 hover:underline"
                  >
                    {a.is_active ? 'Suspendre' : 'Réactiver'}
                  </button>
                </td>
              </tr>
            ))}
            {!loading && artists.length === 0 && (
              <tr>
                <td colSpan={8} className="px-4 py-6 text-center text-neutral-400">
                  Aucun artiste enregistré.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  )
}
