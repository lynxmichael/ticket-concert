import { useCallback, useEffect, useState } from 'react'
import api from '../../services/api'
import { errorMessage, formatDate } from '../../services/format'

export default function Agents() {
  const [data, setData] = useState(null)
  const [form, setForm] = useState({ name: '', email: '', phone: '', password: '' })
  const [showForm, setShowForm] = useState(false)
  const [error, setError] = useState(null)
  const [notice, setNotice] = useState(null)
  const [busyId, setBusyId] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  const load = useCallback(() => {
    api.get('/admin/agents').then((res) => setData(res.data))
  }, [])

  useEffect(load, [load])

  async function create(e) {
    e.preventDefault()
    setError(null)
    setNotice(null)
    setSubmitting(true)
    try {
      await api.post('/admin/agents', form)
      setNotice(`Compte créé pour ${form.name}. Communiquez-lui l'email et le mot de passe.`)
      setForm({ name: '', email: '', phone: '', password: '' })
      setShowForm(false)
      load()
    } catch (err) {
      setError(errorMessage(err, 'Impossible de créer cet agent.'))
    } finally {
      setSubmitting(false)
    }
  }

  async function toggle(agent) {
    setError(null)
    setBusyId(agent.id)
    try {
      await api.put(`/admin/agents/${agent.id}`, { is_active: !agent.is_active })
      load()
    } catch (err) {
      setError(errorMessage(err, 'Opération impossible.'))
    } finally {
      setBusyId(null)
    }
  }

  async function resetPassword(agent) {
    const password = prompt(`Nouveau mot de passe pour ${agent.name} (8 caractères minimum) :`)
    if (!password) return

    setError(null)
    setBusyId(agent.id)
    try {
      await api.put(`/admin/agents/${agent.id}`, { password })
      setNotice(`Mot de passe modifié. ${agent.name} a été déconnecté de ses appareils.`)
      load()
    } catch (err) {
      setError(errorMessage(err, 'Modification impossible.'))
    } finally {
      setBusyId(null)
    }
  }

  async function remove(agent) {
    if (!confirm(`Supprimer définitivement le compte de ${agent.name} ?`)) return

    setError(null)
    setBusyId(agent.id)
    try {
      await api.delete(`/admin/agents/${agent.id}`)
      load()
    } catch (err) {
      setError(errorMessage(err, 'Suppression impossible.'))
    } finally {
      setBusyId(null)
    }
  }

  if (!data) return <p className="text-neutral-400">Chargement…</p>

  const atLimit = data.agents.length >= data.max

  return (
    <div className="max-w-3xl">
      <h1 className="font-display text-2xl font-bold">Agents de contrôle</h1>
      <p className="mt-1 text-sm text-neutral-500">
        Créez un compte par personne qui scanne à l&apos;entrée. Un agent ne peut valider que les
        billets de vos événements, et n&apos;a accès ni à votre portefeuille, ni à vos commandes, ni
        à vos recettes.
      </p>

      <button
        onClick={() => setShowForm((v) => !v)}
        disabled={atLimit}
        className="mt-5 rounded-full bg-ink px-5 py-2.5 text-sm font-medium text-white disabled:opacity-40"
      >
        {atLimit ? `Limite de ${data.max} agents atteinte` : 'Ajouter un agent'}
      </button>

      {notice && <p className="mt-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700">{notice}</p>}
      {error && <p className="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}

      {showForm && (
        <form onSubmit={create} className="mt-4 rounded-2xl border border-neutral-200 bg-white p-5">
          <h2 className="font-display font-semibold">Nouvel agent</h2>

          <div className="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
              <label className="text-sm font-medium text-neutral-700">Nom</label>
              <input
                required
                value={form.name}
                onChange={(e) => setForm({ ...form, name: e.target.value })}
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
              <label className="text-sm font-medium text-neutral-700">
                Téléphone <span className="text-xs text-neutral-400">(facultatif)</span>
              </label>
              <input
                value={form.phone}
                onChange={(e) => setForm({ ...form, phone: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
              />
            </div>
            <div>
              <label className="text-sm font-medium text-neutral-700">Mot de passe</label>
              <input
                required
                minLength={8}
                value={form.password}
                onChange={(e) => setForm({ ...form, password: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
              />
              <p className="mt-1 text-xs text-neutral-400">
                8 caractères minimum. Notez-le : il ne sera plus affiché.
              </p>
            </div>
          </div>

          <button
            type="submit"
            disabled={submitting}
            className="mt-4 rounded-full bg-accent px-6 py-2.5 text-sm font-medium text-white disabled:opacity-50"
          >
            {submitting ? 'Création…' : 'Créer le compte'}
          </button>
        </form>
      )}

      <div className="mt-6 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
        <table className="w-full text-sm">
          <thead className="bg-neutral-50 text-left text-neutral-500">
            <tr>
              <th className="px-4 py-2">Agent</th>
              <th className="px-4 py-2">Scans</th>
              <th className="px-4 py-2">Dernière connexion</th>
              <th className="px-4 py-2">État</th>
              <th className="px-4 py-2" />
            </tr>
          </thead>
          <tbody>
            {data.agents.map((agent) => (
              <tr key={agent.id} className="border-t border-neutral-100">
                <td className="px-4 py-2">
                  <span className="font-medium">{agent.name}</span>
                  <span className="block text-xs text-neutral-400">{agent.email}</span>
                  {agent.phone && <span className="block text-xs text-neutral-400">{agent.phone}</span>}
                </td>
                <td className="px-4 py-2 text-neutral-600">{agent.checkins_count}</td>
                <td className="px-4 py-2 text-neutral-500">
                  {agent.last_login_at ? formatDate(agent.last_login_at, true) : 'Jamais'}
                </td>
                <td className="px-4 py-2">
                  <span
                    className={`rounded-full px-2 py-0.5 text-xs ${
                      agent.is_active ? 'bg-green-100 text-green-700' : 'bg-neutral-200 text-neutral-600'
                    }`}
                  >
                    {agent.is_active ? 'Actif' : 'Désactivé'}
                  </span>
                </td>
                <td className="px-4 py-2 text-right whitespace-nowrap">
                  <button
                    disabled={busyId === agent.id}
                    onClick={() => toggle(agent)}
                    className="text-xs text-blue-600 hover:underline disabled:opacity-40"
                  >
                    {agent.is_active ? 'Désactiver' : 'Réactiver'}
                  </button>
                  <button
                    disabled={busyId === agent.id}
                    onClick={() => resetPassword(agent)}
                    className="ml-3 text-xs text-neutral-600 hover:underline disabled:opacity-40"
                  >
                    Mot de passe
                  </button>
                  <button
                    disabled={busyId === agent.id}
                    onClick={() => remove(agent)}
                    className="ml-3 text-xs text-red-600 hover:underline disabled:opacity-40"
                  >
                    Supprimer
                  </button>
                </td>
              </tr>
            ))}
            {data.agents.length === 0 && (
              <tr>
                <td colSpan={5} className="px-4 py-6 text-center text-neutral-400">
                  Aucun agent pour le moment.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      <p className="mt-4 text-xs text-neutral-400">
        Désactiver un agent le déconnecte immédiatement de tous ses appareils — c&apos;est le geste à
        faire si un téléphone est perdu. La suppression n&apos;est possible que pour un agent
        n&apos;ayant jamais scanné, afin de conserver la trace de qui a validé quel billet.
      </p>
    </div>
  )
}
