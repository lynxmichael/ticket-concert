import { Link } from 'react-router-dom'

function formatDate(dateStr) {
  return new Date(dateStr).toLocaleDateString('fr-FR', {
    weekday: 'short',
    day: 'numeric',
    month: 'long',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function computeStats(ticketTypes) {
  const totalCapacity = ticketTypes.reduce((sum, t) => sum + t.quantity_total, 0)
  const totalSold = ticketTypes.reduce((sum, t) => sum + t.quantity_sold, 0)
  const prices = ticketTypes.map((t) => t.price)

  return {
    totalRemaining: totalCapacity - totalSold,
    totalSold,
    minPrice: prices.length ? Math.min(...prices) : null,
    maxPrice: prices.length ? Math.max(...prices) : null,
  }
}

export default function EventCard({ event }) {
  const ticketTypes = event.ticket_types || []
  const stats = computeStats(ticketTypes)
  const soldOut = ticketTypes.length > 0 && stats.totalRemaining <= 0

  const priceLabel = stats.minPrice === null
    ? null
    : stats.minPrice === stats.maxPrice
      ? `${stats.minPrice.toLocaleString('fr-FR')} FCFA`
      : `${stats.minPrice.toLocaleString('fr-FR')} - ${stats.maxPrice.toLocaleString('fr-FR')} FCFA`

  return (
    <Link
      to={`/evenements/${event.slug}`}
      className="group block overflow-hidden rounded-2xl border border-neutral-200 bg-white transition hover:-translate-y-1 hover:shadow-xl"
    >
      <div className="flex h-40 items-center justify-center bg-gradient-to-br from-ink to-neutral-700 text-white">
        <span className="font-display text-lg opacity-70">🎫 {event.venue}</span>
      </div>
      <div className="p-5">
        <p className="text-xs font-semibold uppercase tracking-wide text-accent">{formatDate(event.event_date)}</p>
        <h3 className="mt-1 font-display text-xl font-semibold text-ink group-hover:text-accent">{event.artist || event.title}</h3>
        {event.artist && <p className="text-xs text-neutral-400">{event.title}</p>}
        <p className="mt-1 text-sm text-neutral-500">{event.venue}</p>

        <div className="mt-3 flex items-center justify-between text-sm">
          {priceLabel && <span className="font-medium text-neutral-800">{priceLabel}</span>}
          <span className={soldOut ? 'font-medium text-red-600' : 'text-neutral-500'}>
            {soldOut ? 'Complet' : `${stats.totalRemaining} place(s) restante(s)`}
          </span>
        </div>
      </div>
    </Link>
  )
}
