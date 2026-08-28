import { useEffect, useMemo, useState } from 'react'
import { useParams } from 'react-router-dom'
import api from '../../services/api'

function formatDate(dateStr) {
  return new Date(dateStr).toLocaleDateString('fr-FR', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function formatFcfa(n) {
  return `${n.toLocaleString('fr-FR')} FCFA`
}

function computeGlobalStats(ticketTypes) {
  const totalCapacity = ticketTypes.reduce((sum, t) => sum + t.quantity_total, 0)
  const totalSold = ticketTypes.reduce((sum, t) => sum + t.quantity_sold, 0)
  const prices = ticketTypes.map((t) => t.price)

  return {
    totalCapacity,
    totalSold,
    totalRemaining: totalCapacity - totalSold,
    minPrice: prices.length ? Math.min(...prices) : 0,
    maxPrice: prices.length ? Math.max(...prices) : 0,
  }
}

function TicketTypeCard({ type, selected, onSelect }) {
  const remaining = type.quantity_total - type.quantity_sold
  const soldOut = remaining <= 0
  const percentSold = type.quantity_total > 0 ? Math.round((type.quantity_sold / type.quantity_total) * 100) : 0

  return (
    <button
      type="button"
      disabled={soldOut}
      onClick={() => onSelect(type.id)}
      className={`w-full rounded-xl border p-4 text-left transition ${
        soldOut
          ? 'cursor-not-allowed border-neutral-200 bg-neutral-50 opacity-60'
          : selected
            ? 'border-accent bg-accent/5 ring-2 ring-accent/30'
            : 'border-neutral-200 bg-white hover:border-accent/60'
      }`}
    >
      <div className="flex items-center justify-between">
        <span className="flex items-center gap-2 font-display font-semibold text-ink">
          <span className="h-3 w-3 rounded-full border border-black/10" style={{ backgroundColor: type.color || '#F5573B' }} />
          {type.name}
        </span>
        <span className="font-display font-semibold text-ink">{formatFcfa(type.price)}</span>
      </div>

      <div className="mt-2 flex items-center justify-between text-xs text-neutral-500">
        <span>{soldOut ? 'Épuisé' : `${remaining} place(s) restante(s)`}</span>
        <span>{type.quantity_sold}/{type.quantity_total} vendus</span>
      </div>

      <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-neutral-100">
        <div
          className={`h-1.5 rounded-full ${soldOut ? 'bg-neutral-300' : 'bg-accent'}`}
          style={{ width: `${percentSold}%` }}
        />
      </div>
    </button>
  )
}

function GlobalStats({ stats }) {
  const priceRange = stats.minPrice === stats.maxPrice
    ? formatFcfa(stats.minPrice)
    : `${stats.minPrice.toLocaleString('fr-FR')} - ${formatFcfa(stats.maxPrice)}`

  return (
    <div className="mt-4 grid grid-cols-3 gap-3 rounded-xl bg-neutral-50 p-4 text-center">
      <div>
        <p className="font-display text-lg font-bold text-ink">{stats.totalRemaining}</p>
        <p className="text-xs text-neutral-500">Places restantes</p>
      </div>
      <div>
        <p className="font-display text-lg font-bold text-ink">{stats.totalSold}</p>
        <p className="text-xs text-neutral-500">Billets vendus</p>
      </div>
      <div>
        <p className="font-display text-lg font-bold text-ink">{priceRange}</p>
        <p className="text-xs text-neutral-500">Gamme de prix</p>
      </div>
    </div>
  )
}

export default function EventDetail() {
  const { slug } = useParams()
  const [event, setEvent] = useState(null)
  const [loading, setLoading] = useState(true)
  const [ticketTypeId, setTicketTypeId] = useState('')
  const [quantity, setQuantity] = useState(1)
  const [form, setForm] = useState({ buyer_name: '', buyer_email: '', buyer_phone: '' })
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState(null)

  useEffect(() => {
    api.get(`/events/${slug}`).then((res) => {
      setEvent(res.data)
      const firstAvailable = res.data.ticket_types.find((t) => t.quantity_total - t.quantity_sold > 0)
      setTicketTypeId(String((firstAvailable ?? res.data.ticket_types[0])?.id ?? ''))
      setLoading(false)
    })
  }, [slug])

  const stats = useMemo(() => (event ? computeGlobalStats(event.ticket_types) : null), [event])

  if (loading) return <div className="mx-auto max-w-3xl px-4 py-10 text-neutral-400">Chargement…</div>
  if (!event) return <div className="mx-auto max-w-3xl px-4 py-10">Événement introuvable.</div>

  const selectedType = event.ticket_types.find((t) => String(t.id) === ticketTypeId)
  const available = selectedType ? selectedType.quantity_total - selectedType.quantity_sold : 0
  const total = selectedType ? selectedType.price * quantity : 0

  function handleSelectType(id) {
    setTicketTypeId(String(id))
    setQuantity(1)
  }

  async function handleSubmit(e) {
    e.preventDefault()
    setError(null)
    setSubmitting(true)
    try {
      const orderRes = await api.post('/orders', {
        ticket_type_id: Number(ticketTypeId),
        quantity,
        ...form,
      })
      const order = orderRes.data
      const payRes = await api.post(`/orders/${order.order_ref}/pay`)
      window.location.href = payRes.data.payment_url
    } catch (err) {
      setError(err.response?.data?.message || 'Une erreur est survenue, réessayez.')
      setSubmitting(false)
    }
  }

  return (
    <div className="mx-auto max-w-3xl px-4 py-10">
      <p className="text-xs font-semibold uppercase tracking-wide text-accent">{formatDate(event.event_date)}</p>
      <h1 className="mt-1 font-display text-3xl font-bold text-ink">{event.artist || event.title}</h1>
      {event.artist && <p className="mt-0.5 text-sm text-neutral-400">{event.title}</p>}
      <p className="mt-1 text-neutral-500">{event.venue} — {event.address}</p>
      {event.description && <p className="mt-4 whitespace-pre-line text-neutral-700">{event.description}</p>}

      <div className="mt-8 rounded-2xl border border-neutral-200 bg-white p-6">
        <h2 className="font-display text-lg font-semibold">Catégories de billets</h2>

        <div className="mt-4 space-y-3">
          {event.ticket_types.map((t) => (
            <TicketTypeCard
              key={t.id}
              type={t}
              selected={String(t.id) === ticketTypeId}
              onSelect={handleSelectType}
            />
          ))}
        </div>

        {stats && <GlobalStats stats={stats} />}
      </div>

      <form onSubmit={handleSubmit} className="mt-6 space-y-5 rounded-2xl border border-neutral-200 bg-white p-6">
        <h2 className="font-display text-lg font-semibold">Réserver vos billets</h2>

        <div>
          <label className="text-sm font-medium text-neutral-700">Nombre de billets</label>
          <input
            type="number"
            min={1}
            max={Math.max(1, Math.min(10, available))}
            value={quantity}
            onChange={(e) => setQuantity(Number(e.target.value))}
            className="mt-1 w-32 rounded-lg border border-neutral-300 px-3 py-2"
          />
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="text-sm font-medium text-neutral-700">Nom complet</label>
            <input
              required
              value={form.buyer_name}
              onChange={(e) => setForm({ ...form, buyer_name: e.target.value })}
              className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
            />
          </div>
          <div>
            <label className="text-sm font-medium text-neutral-700">Téléphone</label>
            <input
              required
              value={form.buyer_phone}
              onChange={(e) => setForm({ ...form, buyer_phone: e.target.value })}
              placeholder="+225 07 00 00 00 00"
              className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
            />
          </div>
        </div>

        <div>
          <label className="text-sm font-medium text-neutral-700">Email</label>
          <input
            required
            type="email"
            value={form.buyer_email}
            onChange={(e) => setForm({ ...form, buyer_email: e.target.value })}
            className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
          />
          <p className="mt-1 text-xs text-neutral-400">Vos billets (QR code + PDF) seront envoyés à cette adresse.</p>
        </div>

        {error && <p className="text-sm text-red-600">{error}</p>}

        <div className="flex items-center justify-between border-t border-neutral-100 pt-4">
          <span className="font-display text-lg font-semibold">{formatFcfa(total)}</span>
          <button
            type="submit"
            disabled={submitting || available <= 0}
            className="rounded-full bg-accent px-6 py-2.5 font-medium text-white transition hover:bg-accent/90 disabled:opacity-50"
          >
            {submitting ? 'Redirection…' : 'Payer (Mobile Money / CB)'}
          </button>
        </div>
      </form>
    </div>
  )
}
