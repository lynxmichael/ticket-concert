import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../services/api'
import { errorMessage, formatDate, formatMoney, statusClasses } from '../../services/format'

const statusLabels = {
  pending: 'En attente',
  approved: 'Validée',
  paid: 'Payée',
  rejected: 'Refusée',
}

const scopeLabels = {
  '': 'Tous les bénéficiaires',
  artists: 'Artistes',
  platform: 'Plateforme (commissions)',
}

export default function Withdrawals() {
  const [data, setData] = useState(null)
  const [status, setStatus] = useState('pending')
  const [scope, setScope] = useState('')
  const [error, setError] = useState(null)
  const [busyId, setBusyId] = useState(null)

  const load = useCallback(() => {
    api
      .get('/admin/super/withdrawals', {
        params: { status: status || undefined, scope: scope || undefined },
      })
      .then((res) => setData(res.data))
  }, [status, scope])

  useEffect(load, [load])

  async function act(withdrawal, action) {
    setError(null)

    let note = null
    if (action === 'reject') {
      note = prompt('Motif du refus (communiqué au bénéficiaire) :')
      if (!note) return
    }
    if (action === 'pay') {
      note = prompt('Référence du versement (facultatif) :') || null
    }

    setBusyId(withdrawal.id)
    try {
      await api.post(`/admin/super/withdrawals/${withdrawal.id}/${action}`, { note })
      load()
    } catch (err) {
      setError(errorMessage(err, 'Opération impossible.'))
    } finally {
      setBusyId(null)
    }
  }

  return (
    <div>
      <h1 className="font-display text-2xl font-bold">Demandes de retrait</h1>
      <p className="mt-1 text-sm text-neutral-500">
        Le montant demandé est déjà réservé sur le solde du bénéficiaire. Un refus le lui recrédite
        automatiquement. Les retraits de commissions de la plateforme apparaissent dans la même liste.
      </p>

      <div className="mt-4 flex flex-wrap gap-2">
        {['pending', 'approved', 'paid', 'rejected', ''].map((s) => (
          <button
            key={s || 'all'}
            onClick={() => setStatus(s)}
            className={`rounded-full px-4 py-1.5 text-sm ${
              status === s ? 'bg-ink text-white' : 'border border-neutral-300 text-neutral-600'
            }`}
          >
            {s ? statusLabels[s] : 'Toutes'}
          </button>
        ))}
      </div>

      <div className="mt-2 flex flex-wrap gap-2">
        {['', 'artists', 'platform'].map((s) => (
          <button
            key={s || 'all-scopes'}
            onClick={() => setScope(s)}
            className={`rounded-full px-4 py-1.5 text-xs ${
              scope === s ? 'bg-neutral-800 text-white' : 'border border-neutral-200 text-neutral-500'
            }`}
          >
            {scopeLabels[s]}
          </button>
        ))}
      </div>

      {error && <p className="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{error}</p>}
      {!data && <p className="mt-6 text-neutral-400">Chargement…</p>}

      {data && (
        <div className="mt-4 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
          <table className="w-full text-sm">
            <thead className="bg-neutral-50 text-left text-neutral-500">
              <tr>
                <th className="px-4 py-2">Référence</th>
                <th className="px-4 py-2">Bénéficiaire</th>
                <th className="px-4 py-2">Montant</th>
                <th className="px-4 py-2">Versement</th>
                <th className="px-4 py-2">Demandé le</th>
                <th className="px-4 py-2">Statut</th>
                <th className="px-4 py-2" />
              </tr>
            </thead>
            <tbody>
              {data.data.map((w) => (
                <tr key={w.id} className="border-t border-neutral-100">
                  <td className="px-4 py-2 font-mono text-xs">{w.reference}</td>
                  <td className="px-4 py-2">
                    {w.user?.role === 'superadmin' || w.user?.role === 'admin' ? (
                      <span className="font-medium">
                        {w.user?.name}
                        <span className="ml-2 rounded-full bg-neutral-800 px-2 py-0.5 text-[10px] text-white">
                          Plateforme
                        </span>
                      </span>
                    ) : (
                      <Link to={`/admin/artistes/${w.user?.id}`} className="font-medium hover:underline">
                        {w.user?.stage_name || w.user?.name}
                      </Link>
                    )}
                    <span className="block text-xs text-neutral-400">{w.user?.email}</span>
                  </td>
                  <td className="px-4 py-2 font-medium">{formatMoney(w.amount)}</td>
                  <td className="px-4 py-2">
                    {w.method_label || w.method}
                    <span className="block text-xs text-neutral-400">
                      {w.account_name}
                      {w.account_number ? ` · ${w.account_number}` : ''}
                    </span>
                    {w.details && (
                      <span className="block text-xs text-neutral-400">
                        {[w.details.brand, w.details.issuer, w.details.bank_name, w.details.swift]
                          .filter(Boolean)
                          .join(' · ')}
                      </span>
                    )}
                  </td>
                  <td className="px-4 py-2 whitespace-nowrap text-neutral-500">{formatDate(w.created_at)}</td>
                  <td className="px-4 py-2">
                    <span
                      className={`rounded-full px-2 py-0.5 text-xs ${
                        w.status === 'paid' ? 'bg-green-100 text-green-700' : statusClasses[w.status] || ''
                      }`}
                    >
                      {statusLabels[w.status] || w.status}
                    </span>
                    {w.details?.self_processed && (
                      <span className="block text-xs text-amber-600">Auto-traité</span>
                    )}
                    {w.note && <span className="block text-xs text-neutral-400">{w.note}</span>}
                  </td>
                  <td className="px-4 py-2 text-right whitespace-nowrap">
                    {['pending', 'approved'].includes(w.status) && (
                      <>
                        {w.status === 'pending' && (
                          <button
                            disabled={busyId === w.id}
                            onClick={() => act(w, 'approve')}
                            className="text-xs text-blue-600 hover:underline disabled:opacity-40"
                          >
                            Valider
                          </button>
                        )}
                        <button
                          disabled={busyId === w.id}
                          onClick={() => act(w, 'pay')}
                          className="ml-3 text-xs text-green-600 hover:underline disabled:opacity-40"
                        >
                          Marquer payé
                        </button>
                        <button
                          disabled={busyId === w.id}
                          onClick={() => act(w, 'reject')}
                          className="ml-3 text-xs text-red-600 hover:underline disabled:opacity-40"
                        >
                          Refuser
                        </button>
                      </>
                    )}
                  </td>
                </tr>
              ))}
              {data.data.length === 0 && (
                <tr>
                  <td colSpan={7} className="px-4 py-6 text-center text-neutral-400">
                    Aucune demande dans cette catégorie.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}
