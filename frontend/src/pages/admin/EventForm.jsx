import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import api from '../../services/api'
import { useAuth } from '../../context/AuthContext.jsx'
import { errorMessage, formatMoney } from '../../services/format'

const empty = {
  title: '',
  artist: '',
  user_id: '',
  slug: '',
  description: '',
  venue: '',
  address: '',
  event_date: '',
  status: 'draft',
}

const defaultTypeColors = ['#F5573B', '#6366F1', '#059669', '#D97706', '#DB2777']

function slugify(str) {
  return str
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/(^-|-$)/g, '')
}

const emptyType = (index = 0) => ({
  name: '',
  price: '',
  quantity_total: '',
  color: defaultTypeColors[index % defaultTypeColors.length],
})

export default function EventForm() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { isSuperAdmin } = useAuth()

  const [eventId, setEventId] = useState(id && id !== 'nouveau' ? id : null)
  const isEdit = Boolean(eventId)

  const [form, setForm] = useState(empty)
  const [ticketTypes, setTicketTypes] = useState([])
  const [newType, setNewType] = useState(emptyType())
  const [editingType, setEditingType] = useState(null)
  const [artists, setArtists] = useState([])

  const [error, setError] = useState(null)
  const [typeError, setTypeError] = useState(null)
  const [notice, setNotice] = useState(null)
  const [saving, setSaving] = useState(false)

  // Le superadmin choisit à quel artiste rattacher l'événement ;
  // un artiste est automatiquement propriétaire de ce qu'il crée.
  useEffect(() => {
    if (isSuperAdmin) {
      api.get('/admin/super/artists').then((res) => setArtists(res.data)).catch(() => {})
    }
  }, [isSuperAdmin])

  useEffect(() => {
    if (!eventId) return
    api
      .get(`/admin/events/${eventId}`)
      .then((res) => {
        setForm({
          ...empty,
          ...res.data,
          user_id: res.data.user_id ?? '',
          event_date: res.data.event_date ? res.data.event_date.slice(0, 16) : '',
        })
        setTicketTypes(res.data.ticket_types || [])
        setNewType(emptyType(res.data.ticket_types?.length || 0))
      })
      .catch((err) => setError(errorMessage(err, 'Événement introuvable.')))
  }, [eventId])

  async function handleSubmit(e) {
    e.preventDefault()
    setError(null)
    setNotice(null)
    setSaving(true)

    const payload = {
      ...form,
      // Le backend attend null, pas une chaîne vide, quand aucun artiste n'est choisi.
      user_id: form.user_id === '' ? null : Number(form.user_id),
    }

    try {
      if (isEdit) {
        await api.put(`/admin/events/${eventId}`, payload)
        setNotice('Modifications enregistrées.')
      } else {
        const res = await api.post('/admin/events', payload)
        // On reste sur la page : les catégories se créent une fois l'événement existant.
        setEventId(res.data.id)
        setTicketTypes(res.data.ticket_types || [])
        setNotice('Événement créé. Ajoutez maintenant ses catégories de billets.')
        navigate(`/admin/events/${res.data.id}`, { replace: true })
      }
    } catch (err) {
      setError(errorMessage(err, "Erreur lors de l'enregistrement."))
    } finally {
      setSaving(false)
    }
  }

  async function handleAddType(e) {
    e.preventDefault()
    setTypeError(null)

    if (!eventId) {
      setTypeError("Enregistrez d'abord l'événement, puis ajoutez ses catégories.")
      return
    }

    try {
      const res = await api.post(`/admin/events/${eventId}/ticket-types`, {
        name: newType.name,
        price: Number(newType.price),
        quantity_total: Number(newType.quantity_total),
        color: newType.color,
      })
      const updated = [...ticketTypes, res.data]
      setTicketTypes(updated)
      setNewType(emptyType(updated.length))
    } catch (err) {
      setTypeError(errorMessage(err, "Impossible d'ajouter cette catégorie."))
    }
  }

  async function handleUpdateType(e) {
    e.preventDefault()
    setTypeError(null)
    try {
      const res = await api.put(`/admin/events/${eventId}/ticket-types/${editingType.id}`, {
        name: editingType.name,
        price: Number(editingType.price),
        quantity_total: Number(editingType.quantity_total),
        color: editingType.color,
      })
      setTicketTypes(ticketTypes.map((t) => (t.id === res.data.id ? res.data : t)))
      setEditingType(null)
    } catch (err) {
      setTypeError(errorMessage(err, 'Modification impossible.'))
    }
  }

  async function handleDeleteType(type) {
    if (!confirm(`Supprimer la catégorie « ${type.name} » ?`)) return
    setTypeError(null)
    try {
      await api.delete(`/admin/events/${eventId}/ticket-types/${type.id}`)
      setTicketTypes(ticketTypes.filter((t) => t.id !== type.id))
    } catch (err) {
      setTypeError(errorMessage(err, 'Suppression impossible.'))
    }
  }

  return (
    <div className="max-w-2xl">
      <h1 className="font-display text-2xl font-bold">
        {isEdit ? "Modifier l'événement" : 'Nouvel événement'}
      </h1>

      <form onSubmit={handleSubmit} className="mt-6 space-y-4 rounded-2xl border border-neutral-200 bg-white p-6">
        {isSuperAdmin && (
          <div>
            <label className="text-sm font-medium text-neutral-700">Compte artiste</label>
            <select
              value={form.user_id ?? ''}
              onChange={(e) => setForm({ ...form, user_id: e.target.value })}
              className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
            >
              <option value="">— Aucun (recette non affectée) —</option>
              {artists.map((a) => (
                <option key={a.id} value={a.id}>
                  {a.display_name} ({a.email}) — commission {a.commission_rate} %
                </option>
              ))}
            </select>
            <p className="mt-1 text-xs text-neutral-400">
              C&apos;est ce compte qui sera crédité à chaque billet vendu.
            </p>
          </div>
        )}

        <div>
          <label className="text-sm font-medium text-neutral-700">Nom de l&apos;artiste affiché</label>
          <input
            value={form.artist || ''}
            onChange={(e) => setForm({ ...form, artist: e.target.value })}
            placeholder="Ex : Didier Bilé"
            className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
          />
          <p className="mt-1 text-xs text-neutral-400">
            Affiché en grand sur le billet et l&apos;email. Laissez vide pour utiliser le titre.
          </p>
        </div>

        <div>
          <label className="text-sm font-medium text-neutral-700">Titre de l&apos;événement</label>
          <input
            required
            value={form.title}
            onChange={(e) =>
              setForm({
                ...form,
                title: e.target.value,
                slug: form.slug || slugify(e.target.value),
              })
            }
            placeholder="Ex : Live à l'Espace Latrille"
            className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
          />
        </div>

        <div>
          <label className="text-sm font-medium text-neutral-700">Slug (URL)</label>
          <input
            value={form.slug}
            onChange={(e) => setForm({ ...form, slug: slugify(e.target.value) })}
            className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2 font-mono text-sm"
            placeholder="généré depuis le titre si laissé vide"
          />
        </div>

        <div>
          <label className="text-sm font-medium text-neutral-700">Description</label>
          <textarea
            rows={3}
            value={form.description || ''}
            onChange={(e) => setForm({ ...form, description: e.target.value })}
            className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
          />
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="text-sm font-medium text-neutral-700">Lieu</label>
            <input
              required
              value={form.venue}
              onChange={(e) => setForm({ ...form, venue: e.target.value })}
              className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
            />
          </div>
          <div>
            <label className="text-sm font-medium text-neutral-700">Adresse</label>
            <input
              value={form.address || ''}
              onChange={(e) => setForm({ ...form, address: e.target.value })}
              className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
            />
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="text-sm font-medium text-neutral-700">Date &amp; heure</label>
            <input
              required
              type="datetime-local"
              value={form.event_date}
              onChange={(e) => setForm({ ...form, event_date: e.target.value })}
              className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
            />
          </div>
          <div>
            <label className="text-sm font-medium text-neutral-700">Statut</label>
            <select
              value={form.status}
              onChange={(e) => setForm({ ...form, status: e.target.value })}
              className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
            >
              <option value="draft">Brouillon</option>
              <option value="published">Publié</option>
              <option value="cancelled">Annulé</option>
            </select>
            <p className="mt-1 text-xs text-neutral-400">
              Seuls les événements « Publié » sont visibles et achetables sur le site.
            </p>
          </div>
        </div>

        {error && <p className="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}
        {notice && <p className="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700">{notice}</p>}

        <div className="flex gap-3">
          <button
            type="submit"
            disabled={saving}
            className="rounded-full bg-ink px-6 py-2.5 font-medium text-white disabled:opacity-50"
          >
            {saving ? 'Enregistrement…' : 'Enregistrer'}
          </button>
          <button
            type="button"
            onClick={() => navigate('/admin/events')}
            className="rounded-full border border-neutral-300 px-6 py-2.5 text-sm"
          >
            Retour à la liste
          </button>
        </div>
      </form>

      <div className="mt-8">
        <h2 className="font-display text-lg font-semibold">Catégories de billets</h2>
        <p className="mt-1 text-sm text-neutral-500">
          Chaque catégorie a son prix, son quota et sa couleur : celle-ci teinte le billet PDF et le QR code.
        </p>

        {!isEdit && (
          <p className="mt-3 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Enregistrez d&apos;abord l&apos;événement ci-dessus : les catégories s&apos;ajoutent ensuite.
          </p>
        )}

        {isEdit && (
          <>
            <div className="mt-3 space-y-2">
              {ticketTypes.map((t) =>
                editingType?.id === t.id ? (
                  <form
                    key={t.id}
                    onSubmit={handleUpdateType}
                    className="flex flex-wrap items-end gap-3 rounded-lg border border-ink bg-white px-4 py-3"
                  >
                    <div>
                      <label className="text-xs text-neutral-500">Nom</label>
                      <input
                        required
                        value={editingType.name}
                        onChange={(e) => setEditingType({ ...editingType, name: e.target.value })}
                        className="mt-1 block w-32 rounded-lg border border-neutral-300 px-2 py-1.5 text-sm"
                      />
                    </div>
                    <div>
                      <label className="text-xs text-neutral-500">Prix</label>
                      <input
                        required
                        type="number"
                        min={0}
                        value={editingType.price}
                        onChange={(e) => setEditingType({ ...editingType, price: e.target.value })}
                        className="mt-1 block w-28 rounded-lg border border-neutral-300 px-2 py-1.5 text-sm"
                      />
                    </div>
                    <div>
                      <label className="text-xs text-neutral-500">Quota</label>
                      <input
                        required
                        type="number"
                        min={t.quantity_sold || 1}
                        value={editingType.quantity_total}
                        onChange={(e) => setEditingType({ ...editingType, quantity_total: e.target.value })}
                        className="mt-1 block w-24 rounded-lg border border-neutral-300 px-2 py-1.5 text-sm"
                      />
                    </div>
                    <div>
                      <label className="text-xs text-neutral-500">Couleur</label>
                      <input
                        type="color"
                        value={editingType.color}
                        onChange={(e) => setEditingType({ ...editingType, color: e.target.value })}
                        className="mt-1 block h-9 w-14 rounded-lg border border-neutral-300"
                      />
                    </div>
                    <button type="submit" className="rounded-lg bg-ink px-4 py-1.5 text-sm text-white">
                      Enregistrer
                    </button>
                    <button
                      type="button"
                      onClick={() => setEditingType(null)}
                      className="rounded-lg border border-neutral-300 px-3 py-1.5 text-sm"
                    >
                      Annuler
                    </button>
                  </form>
                ) : (
                  <div
                    key={t.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-neutral-200 bg-white px-4 py-3"
                  >
                    <div className="flex items-center gap-3">
                      <span
                        className="h-4 w-4 rounded-full border border-black/10"
                        style={{ backgroundColor: t.color }}
                      />
                      <span className="text-sm">
                        <span className="font-medium">{t.name}</span> — {formatMoney(t.price)} (
                        {t.quantity_sold}/{t.quantity_total} vendus)
                      </span>
                    </div>
                    <div className="flex gap-3">
                      <button
                        onClick={() => setEditingType({ ...t })}
                        className="text-xs text-neutral-600 hover:underline"
                      >
                        Modifier
                      </button>
                      <button
                        onClick={() => handleDeleteType(t)}
                        className="text-xs text-red-600 hover:underline"
                      >
                        Supprimer
                      </button>
                    </div>
                  </div>
                )
              )}
              {ticketTypes.length === 0 && (
                <p className="text-sm text-neutral-400">
                  Aucune catégorie. Sans catégorie, l&apos;événement ne peut pas être acheté.
                </p>
              )}
            </div>

            {typeError && (
              <p className="mt-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{typeError}</p>
            )}

            <form
              onSubmit={handleAddType}
              className="mt-4 flex flex-wrap items-end gap-3 rounded-2xl border border-dashed border-neutral-300 p-4"
            >
              <div>
                <label className="text-xs text-neutral-500">Nom</label>
                <input
                  required
                  value={newType.name}
                  onChange={(e) => setNewType({ ...newType, name: e.target.value })}
                  className="mt-1 block w-32 rounded-lg border border-neutral-300 px-2 py-1.5 text-sm"
                  placeholder="VIP"
                />
              </div>
              <div>
                <label className="text-xs text-neutral-500">Prix (FCFA)</label>
                <input
                  required
                  type="number"
                  min={0}
                  value={newType.price}
                  onChange={(e) => setNewType({ ...newType, price: e.target.value })}
                  className="mt-1 block w-28 rounded-lg border border-neutral-300 px-2 py-1.5 text-sm"
                />
              </div>
              <div>
                <label className="text-xs text-neutral-500">Quantité</label>
                <input
                  required
                  type="number"
                  min={1}
                  value={newType.quantity_total}
                  onChange={(e) => setNewType({ ...newType, quantity_total: e.target.value })}
                  className="mt-1 block w-24 rounded-lg border border-neutral-300 px-2 py-1.5 text-sm"
                />
              </div>
              <div>
                <label className="text-xs text-neutral-500">Couleur</label>
                <input
                  type="color"
                  value={newType.color}
                  onChange={(e) => setNewType({ ...newType, color: e.target.value })}
                  className="mt-1 block h-9 w-14 rounded-lg border border-neutral-300"
                />
              </div>
              <button type="submit" className="rounded-lg bg-accent px-4 py-1.5 text-sm font-medium text-white">
                Ajouter
              </button>
            </form>
          </>
        )}
      </div>
    </div>
  )
}
