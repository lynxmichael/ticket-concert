import { useCallback, useEffect, useState } from 'react'
import api from '../../services/api'
import { formatDate, formatMoney, statusClasses, statusLabels } from '../../services/format'

export default function Orders() {
  const [data, setData] = useState(null)
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [detail, setDetail] = useState(null)

  const load = useCallback(() => {
    api
      .get('/admin/orders', { params: { status: status || undefined, search: search || undefined, page } })
      .then((res) => setData(res.data))
  }, [status, search, page])

  useEffect(load, [load])

  async function openDetail(order) {
    const res = await api.get(`/admin/orders/${order.id}`)
    setDetail(res.data)
  }

  return (
    <div>
      <h1 className="font-display text-2xl font-bold">Commandes</h1>

      <div className="mt-4 flex flex-wrap gap-3">
        <input
          value={search}
          onChange={(e) => {
            setPage(1)
            setSearch(e.target.value)
          }}
          placeholder="Référence, nom, email, téléphone…"
          className="w-64 rounded-lg border border-neutral-300 px-3 py-2 text-sm"
        />
        <select
          value={status}
          onChange={(e) => {
            setPage(1)
            setStatus(e.target.value)
          }}
          className="rounded-lg border border-neutral-300 px-3 py-2 text-sm"
        >
          <option value="">Tous les statuts</option>
          <option value="paid">Payées</option>
          <option value="pending">En attente</option>
          <option value="failed">Échouées</option>
          <option value="cancelled">Annulées</option>
        </select>
      </div>

      {!data && <p className="mt-6 text-neutral-400">Chargement…</p>}

      {data && (
        <>
          <div className="mt-4 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
            <table className="w-full text-sm">
              <thead className="bg-neutral-50 text-left text-neutral-500">
                <tr>
                  <th className="px-4 py-2">Référence</th>
                  <th className="px-4 py-2">Événement</th>
                  <th className="px-4 py-2">Client</th>
                  <th className="px-4 py-2">Qté</th>
                  <th className="px-4 py-2">Montant</th>
                  <th className="px-4 py-2">Statut</th>
                  <th className="px-4 py-2">Date</th>
                  <th className="px-4 py-2" />
                </tr>
              </thead>
              <tbody>
                {data.data.map((o) => (
                  <tr key={o.id} className="border-t border-neutral-100">
                    <td className="px-4 py-2 font-mono text-xs">{o.order_ref}</td>
                    <td className="px-4 py-2">{o.event?.title}</td>
                    <td className="px-4 py-2">
                      {o.buyer_name}
                      <span className="block text-xs text-neutral-400">{o.buyer_phone}</span>
                    </td>
                    <td className="px-4 py-2">{o.quantity}</td>
                    <td className="px-4 py-2">{formatMoney(o.total_amount)}</td>
                    <td className="px-4 py-2">
                      <span className={`rounded-full px-2 py-0.5 text-xs ${statusClasses[o.status] || ''}`}>
                        {statusLabels[o.status] || o.status}
                      </span>
                    </td>
                    <td className="px-4 py-2 whitespace-nowrap text-neutral-500">{formatDate(o.created_at)}</td>
                    <td className="px-4 py-2 text-right">
                      <button onClick={() => openDetail(o)} className="text-xs text-neutral-600 hover:underline">
                        Billets
                      </button>
                    </td>
                  </tr>
                ))}
                {data.data.length === 0 && (
                  <tr>
                    <td colSpan={8} className="px-4 py-6 text-center text-neutral-400">
                      Aucune commande.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          {data.last_page > 1 && (
            <div className="mt-4 flex items-center gap-3 text-sm">
              <button
                disabled={page <= 1}
                onClick={() => setPage((p) => p - 1)}
                className="rounded-lg border border-neutral-300 px-3 py-1.5 disabled:opacity-40"
              >
                Précédent
              </button>
              <span className="text-neutral-500">
                Page {data.current_page} / {data.last_page}
              </span>
              <button
                disabled={page >= data.last_page}
                onClick={() => setPage((p) => p + 1)}
                className="rounded-lg border border-neutral-300 px-3 py-1.5 disabled:opacity-40"
              >
                Suivant
              </button>
            </div>
          )}
        </>
      )}

      {/* Détail : sert à retrouver un code quand le client a perdu son email */}
      {detail && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
          onClick={() => setDetail(null)}
        >
          <div
            className="max-h-[80vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-6"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="flex items-start justify-between">
              <div>
                <p className="font-display font-semibold">{detail.order_ref}</p>
                <p className="text-sm text-neutral-500">
                  {detail.buyer_name} · {detail.buyer_email}
                </p>
              </div>
              <button onClick={() => setDetail(null)} className="text-sm text-neutral-400">
                Fermer
              </button>
            </div>

            <p className="mt-4 text-sm text-neutral-500">
              {detail.event?.title} — {detail.ticketType?.name || detail.ticket_type?.name}
            </p>

            <ul className="mt-3 space-y-2">
              {detail.tickets?.map((t) => (
                <li key={t.id} className="flex items-center justify-between rounded-lg border border-neutral-200 px-3 py-2">
                  <span className="font-mono text-xs">{t.code}</span>
                  <span
                    className={`text-xs ${
                      t.status === 'used' ? 'text-amber-600' : t.status === 'cancelled' ? 'text-red-600' : 'text-green-600'
                    }`}
                  >
                    {t.status === 'used'
                      ? `Scanné le ${formatDate(t.used_at, true)}`
                      : t.status === 'cancelled'
                        ? 'Annulé'
                        : 'Valide'}
                  </span>
                </li>
              ))}
              {(!detail.tickets || detail.tickets.length === 0) && (
                <li className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                  Les billets sont en cours de génération. Actualisez cette commande dans quelques instants.
                </li>
              )}
            </ul>
          </div>
        </div>
      )}
    </div>
  )
}
