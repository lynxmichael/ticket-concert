import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import api from '../../services/api'

export default function DemoPayment() {
  const { orderRef } = useParams()
  const [order, setOrder] = useState(null)
  const [loading, setLoading] = useState(true)
  const [processing, setProcessing] = useState(false)

  useEffect(() => {
    api
      .get(`/orders/${orderRef}`)
      .then((res) => setOrder(res.data))
      .finally(() => setLoading(false))
  }, [orderRef])

  async function handleResult(result) {
    setProcessing(true)
    try {
      await api.post(`/orders/${orderRef}/demo-confirm`, { result })
    } finally {
      window.location.href = `/paiement/retour/${orderRef}`
    }
  }

  if (loading) {
    return <div className="mx-auto max-w-sm px-4 py-16 text-center text-neutral-400">Chargement…</div>
  }

  return (
    <div className="mx-auto max-w-sm px-4 py-16">
      <div className="rounded-xl border-2 border-dashed border-amber-400 bg-amber-50 p-3 text-center text-xs font-medium text-amber-700">
        Mode démonstration — aucun vrai paiement n'est effectué
      </div>

      <div className="mt-6 rounded-2xl border border-neutral-200 bg-white p-6 text-center">
        <p className="text-sm text-neutral-500">Simulateur de paiement</p>

        {order && (
          <>
            <p className="mt-2 font-display text-2xl font-bold text-ink">
              {order.total_amount.toLocaleString('fr-FR')} {order.currency}
            </p>
            <p className="mt-1 text-sm text-neutral-500">
              {order.event} — {order.ticket_type} × {order.quantity}
            </p>
            <p className="mt-1 font-mono text-xs text-neutral-400">{order.order_ref}</p>
          </>
        )}

        <div className="mt-6 space-y-3">
          <button
            disabled={processing}
            onClick={() => handleResult('success')}
            className="w-full rounded-full bg-green-600 py-2.5 font-medium text-white transition hover:bg-green-700 disabled:opacity-50"
          >
            {processing ? 'Traitement…' : '✅ Simuler un paiement réussi'}
          </button>
          <button
            disabled={processing}
            onClick={() => handleResult('failed')}
            className="w-full rounded-full border border-red-300 py-2.5 font-medium text-red-600 transition hover:bg-red-50 disabled:opacity-50"
          >
            {processing ? 'Traitement…' : '❌ Simuler un paiement échoué'}
          </button>
        </div>
      </div>
    </div>
  )
}
