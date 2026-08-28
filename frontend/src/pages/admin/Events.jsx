import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../services/api'
import { useAuth } from '../../context/AuthContext.jsx'
import { errorMessage, formatDate, statusClasses, statusLabels } from '../../services/format'

export default function Events() {
  const { isSuperAdmin } = useAuth()
  const [events, setEvents] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  function load() {
    setLoading(true)
    api
      .get('/admin/events')
      .then((res) => setEvents(res.data))
      .catch((err) => setError(errorMessage(err, 'Impossible de charger les événements.')))
      .finally(() => setLoading(false))
  }

  useEffect(load, [])

  async function handleDelete(event) {
    if (!confirm(`Supprimer « ${event.title} » ? Cette action est irréversible.`)) return
    try {
      await api.delete(`/admin/events/${event.id}`)
      load()
    } catch (err) {
      alert(errorMessage(err, 'Suppression impossible.'))
    }
  }

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="font-display text-2xl font-bold">Événements</h1>
        <Link
          to="/admin/events/nouveau"
          className="rounded-full bg-accent px-5 py-2 text-sm font-medium text-white hover:bg-accent/90"
        >
          + Nouvel événement
        </Link>
      </div>

      {error && <p className="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}
      {loading && <p className="mt-6 text-neutral-400">Chargement…</p>}

      <div className="mt-6 grid gap-4">
        {events.map((event) => (
          <div
            key={event.id}
            className="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-neutral-200 bg-white p-5"
          >
            <div>
              <div className="flex items-center gap-2">
                <p className="font-display font-semibold">{event.title}</p>
                <span className={`rounded-full px-2 py-0.5 text-xs ${statusClasses[event.status] || ''}`}>
                  {statusLabels[event.status]}
                </span>
              </div>
              <p className="text-sm text-neutral-500">
                {formatDate(event.event_date, true)} · {event.venue}
              </p>
              <p className="mt-1 text-xs text-neutral-400">
                {isSuperAdmin && (
                  <>
                    Artiste :{' '}
                    {event.owner ? (
                      <span className="font-medium text-neutral-600">
                        {event.owner.stage_name || event.owner.name}
                      </span>
                    ) : (
                      <span className="text-amber-600">non rattaché</span>
                    )}{' '}
                    ·{' '}
                  </>
                )}
                {event.ticket_types?.length || 0} catégorie(s) · {event.paid_orders_count ?? 0} commande(s) payée(s)
              </p>
            </div>
            <div className="flex gap-2">
              <Link
                to={`/admin/events/${event.id}`}
                className="rounded-lg border border-neutral-300 px-4 py-2 text-sm hover:border-ink"
              >
                Modifier
              </Link>
              <button
                onClick={() => handleDelete(event)}
                className="rounded-lg border border-red-200 px-4 py-2 text-sm text-red-600 hover:bg-red-50"
              >
                Supprimer
              </button>
            </div>
          </div>
        ))}
        {!loading && events.length === 0 && (
          <p className="text-neutral-400">Aucun événement pour le moment.</p>
        )}
      </div>
    </div>
  )
}
