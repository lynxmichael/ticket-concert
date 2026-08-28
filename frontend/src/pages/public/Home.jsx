import { useEffect, useState } from 'react'
import api from '../../services/api'
import EventCard from '../../components/EventCard.jsx'

export default function Home() {
  const [events, setEvents] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  useEffect(() => {
    api
      .get('/events')
      .then((res) => setEvents(res.data))
      .catch(() => setError("Impossible de charger les événements pour le moment."))
      .finally(() => setLoading(false))
  }, [])

  return (
    <div className="mx-auto max-w-5xl px-4 py-10">
      <h1 className="font-display text-3xl font-bold text-ink">Concerts à venir</h1>
      <p className="mt-2 text-neutral-500">Réservez vos billets en quelques secondes, paiement Mobile Money ou carte.</p>

      {loading && <p className="mt-10 text-neutral-400">Chargement…</p>}
      {error && <p className="mt-10 text-red-600">{error}</p>}
      {!loading && !error && events.length === 0 && (
        <p className="mt-10 text-neutral-400">Aucun événement disponible pour le moment.</p>
      )}

      <div className="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-2">
        {events.map((event) => (
          <EventCard key={event.id} event={event} />
        ))}
      </div>
    </div>
  )
}
