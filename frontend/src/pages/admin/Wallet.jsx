import { useCallback, useEffect, useMemo, useState } from 'react'
import api from '../../services/api'
import { useAuth } from '../../context/AuthContext.jsx'
import LineChart from '../../components/admin/LineChart.jsx'
import { errorMessage, formatDate, formatMoney, statusClasses, statusLabels } from '../../services/format'

const typeLabels = {
  sale: 'Vente',
  commission: 'Commission encaissée',
  commission_refund: 'Commission annulée',
  withdrawal: 'Retrait demandé',
  withdrawal_refund: 'Retrait refusé (recrédité)',
  refund: 'Remboursement',
  adjustment: 'Ajustement',
}

export default function Wallet() {
  const { user, refresh } = useAuth()
  const [wallet, setWallet] = useState(null)
  const [catalogue, setCatalogue] = useState(null)
  const [transactions, setTransactions] = useState([])
  const [withdrawals, setWithdrawals] = useState([])
  const [showForm, setShowForm] = useState(false)
  const [form, setForm] = useState({
    amount: '',
    method: '',
    account_name: '',
    account_number: '',
    details: {},
  })
  const [error, setError] = useState(null)
  const [notice, setNotice] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  const load = useCallback(async () => {
    const [w, m, t, wd] = await Promise.all([
      api.get('/admin/wallet'),
      api.get('/admin/wallet/methods'),
      api.get('/admin/wallet/transactions'),
      api.get('/admin/wallet/withdrawals'),
    ])
    setWallet(w.data)
    setCatalogue(m.data)
    setTransactions(t.data.data)
    setWithdrawals(wd.data.data)
    setForm((f) => ({ ...f, method: f.method || m.data.methods[0]?.key || '' }))
  }, [])

  useEffect(() => {
    load()
  }, [load])

  useEffect(() => {
    setForm((f) => ({
      ...f,
      account_name: f.account_name || user?.display_name || user?.name || '',
    }))
  }, [user])

  // Le formulaire se construit à partir du catalogue renvoyé par l'API :
  // ajouter un opérateur côté serveur suffit à le faire apparaître ici.
  const selected = useMemo(
    () => catalogue?.methods.find((m) => m.key === form.method) || null,
    [catalogue, form.method]
  )

  const grouped = useMemo(() => {
    if (!catalogue) return []
    const map = new Map()
    catalogue.methods.forEach((m) => {
      if (!map.has(m.group)) map.set(m.group, { label: m.group_label, items: [] })
      map.get(m.group).items.push(m)
    })
    return [...map.values()]
  }, [catalogue])

  function pickMethod(key) {
    // On repart d'un identifiant vide : un IBAN laissé dans le champ après être
    // passé sur « Orange Money » serait refusé par la validation, sans que le
    // message soit très parlant.
    setForm((f) => ({ ...f, method: key, account_number: '', details: {} }))
  }

  async function handleWithdraw(e) {
    e.preventDefault()
    setError(null)
    setNotice(null)
    setSubmitting(true)
    try {
      await api.post('/admin/wallet/withdrawals', { ...form, amount: Number(form.amount) })
      setNotice('Demande envoyée. Elle sera traitée par l\u2019administration.')
      setShowForm(false)
      setForm((f) => ({ ...f, amount: '' }))
      await load()
      await refresh()
    } catch (err) {
      setError(errorMessage(err, 'Impossible d\u2019enregistrer la demande.'))
    } finally {
      setSubmitting(false)
    }
  }

  if (!wallet || !catalogue) return <p className="text-neutral-400">Chargement…</p>

  const isPlatform = wallet.kind === 'platform'
  const chartData = wallet.history.map((d) => ({ date: d.date, value: d.balance }))
  const hasPending = withdrawals.some((w) => ['pending', 'approved'].includes(w.status))
  const minAmount = catalogue.min_amount

  return (
    <div className="max-w-4xl">
      <h1 className="font-display text-2xl font-bold">
        {isPlatform ? 'Portefeuille de la plateforme' : 'Mon portefeuille'}
      </h1>
      <p className="mt-1 text-sm text-neutral-500">
        {isPlatform
          ? 'Chaque vente verse ici la commission prélevée sur la part de l\u2019artiste. Les retraits suivent le même circuit que ceux des artistes.'
          : `Chaque billet vendu crédite ce compte, déduction faite de la commission plateforme de ${wallet.commission_rate} %.`}
      </p>

      <div className="mt-6 rounded-2xl bg-ink p-6 text-white">
        <p className="text-xs uppercase tracking-wide text-white/50">Solde disponible</p>
        <p className="font-display text-4xl font-bold">{formatMoney(wallet.balance)}</p>

        <div className="mt-5 grid grid-cols-3 gap-4 border-t border-white/10 pt-4 text-sm">
          <div>
            <p className="text-white/50">Retrait en cours</p>
            <p className="font-medium">{formatMoney(wallet.pending_balance)}</p>
          </div>
          <div>
            <p className="text-white/50">{isPlatform ? 'Commissions encaissées' : 'Total gagné'}</p>
            <p className="font-medium">
              {formatMoney(isPlatform ? wallet.commission_earned : wallet.total_earned)}
            </p>
          </div>
          <div>
            <p className="text-white/50">Total retiré</p>
            <p className="font-medium">{formatMoney(wallet.total_withdrawn)}</p>
          </div>
        </div>

        <button
          onClick={() => setShowForm((v) => !v)}
          disabled={hasPending || wallet.balance < minAmount}
          className="mt-5 rounded-full bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent/90 disabled:opacity-40"
        >
          {hasPending ? 'Demande déjà en cours' : 'Demander un retrait'}
        </button>
      </div>

      {notice && <p className="mt-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700">{notice}</p>}

      {showForm && (
        <form onSubmit={handleWithdraw} className="mt-4 rounded-2xl border border-neutral-200 bg-white p-5">
          <h2 className="font-display font-semibold">Demande de retrait</h2>

          {/* Choix de l'opérateur */}
          <div className="mt-4 space-y-4">
            {grouped.map((group) => (
              <div key={group.label}>
                <p className="text-xs font-medium uppercase tracking-wide text-neutral-400">{group.label}</p>
                <div className="mt-2 flex flex-wrap gap-2">
                  {group.items.map((m) => {
                    const active = form.method === m.key
                    return (
                      <button
                        type="button"
                        key={m.key}
                        onClick={() => pickMethod(m.key)}
                        className={`flex items-center gap-2 rounded-xl border px-3 py-2 text-sm transition ${
                          active
                            ? 'border-ink bg-ink text-white'
                            : 'border-neutral-200 text-neutral-700 hover:border-neutral-400'
                        }`}
                      >
                        <span
                          className="h-2.5 w-2.5 shrink-0 rounded-full"
                          style={{ backgroundColor: m.color || '#a3a3a3' }}
                        />
                        {m.label}
                      </button>
                    )
                  })}
                </div>
              </div>
            ))}
          </div>

          {selected?.help && (
            <p className="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">{selected.help}</p>
          )}

          <div className="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
              <label className="text-sm font-medium text-neutral-700">Montant (FCFA)</label>
              <input
                required
                type="number"
                min={minAmount}
                max={wallet.balance}
                value={form.amount}
                onChange={(e) => setForm({ ...form, amount: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
              />
              <p className="mt-1 text-xs text-neutral-400">
                Minimum {formatMoney(minAmount)} · disponible {formatMoney(wallet.balance)}
              </p>
            </div>

            <div>
              <label className="text-sm font-medium text-neutral-700">Nom du bénéficiaire</label>
              <input
                required
                value={form.account_name}
                onChange={(e) => setForm({ ...form, account_name: e.target.value })}
                className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
              />
            </div>

            {selected && selected.field !== 'none' && (
              <div>
                <label className="text-sm font-medium text-neutral-700">{selected.field_label}</label>
                <input
                  required
                  inputMode={selected.field === 'phone' || selected.field === 'card' ? 'numeric' : 'text'}
                  maxLength={selected.field === 'card' ? 4 : undefined}
                  placeholder={selected.placeholder || ''}
                  value={form.account_number}
                  onChange={(e) => setForm({ ...form, account_number: e.target.value })}
                  className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
                />
              </div>
            )}

            {Object.entries(selected?.extra || {}).map(([name, extra]) => (
              <div key={name}>
                <label className="text-sm font-medium text-neutral-700">
                  {extra.label}
                  {!extra.required && <span className="ml-1 text-xs text-neutral-400">(facultatif)</span>}
                </label>
                {extra.options ? (
                  <select
                    required={extra.required}
                    value={form.details[name] || ''}
                    onChange={(e) => setForm({ ...form, details: { ...form.details, [name]: e.target.value } })}
                    className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
                  >
                    <option value="">—</option>
                    {extra.options.map((o) => (
                      <option key={o} value={o}>
                        {o}
                      </option>
                    ))}
                  </select>
                ) : (
                  <input
                    required={extra.required}
                    value={form.details[name] || ''}
                    onChange={(e) => setForm({ ...form, details: { ...form.details, [name]: e.target.value } })}
                    className="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2"
                  />
                )}
              </div>
            ))}
          </div>

          {error && <p className="mt-3 text-sm text-red-600">{error}</p>}

          <button
            type="submit"
            disabled={submitting || !form.method}
            className="mt-4 rounded-full bg-ink px-6 py-2.5 text-sm font-medium text-white disabled:opacity-50"
          >
            {submitting ? 'Envoi…' : 'Envoyer la demande'}
          </button>
        </form>
      )}

      <div className="mt-6 rounded-2xl border border-neutral-200 bg-white p-5">
        <LineChart data={chartData} label="Évolution du solde (30 derniers jours)" />
      </div>

      <div className="mt-6">
        <h2 className="font-display text-lg font-semibold">Mouvements du solde</h2>
        <div className="mt-3 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
          <table className="w-full text-sm">
            <thead className="bg-neutral-50 text-left text-neutral-500">
              <tr>
                <th className="px-4 py-2">Date</th>
                <th className="px-4 py-2">Opération</th>
                <th className="px-4 py-2 text-right">Montant</th>
                <th className="px-4 py-2 text-right">Solde après</th>
              </tr>
            </thead>
            <tbody>
              {transactions.map((t) => (
                <tr key={t.id} className="border-t border-neutral-100">
                  <td className="px-4 py-2 whitespace-nowrap text-neutral-500">{formatDate(t.created_at, true)}</td>
                  <td className="px-4 py-2">
                    <span className="font-medium">{typeLabels[t.type] || t.type}</span>
                    <span className="block text-xs text-neutral-400">{t.description}</span>
                    {t.meta?.commission_amount > 0 && (
                      <span className="block text-xs text-neutral-400">
                        Brut {formatMoney(t.meta.gross_amount)} − commission {t.meta.commission_rate} % (
                        {formatMoney(t.meta.commission_amount)})
                      </span>
                    )}
                  </td>
                  <td
                    className={`px-4 py-2 text-right font-medium ${
                      t.direction === 'debit' ? 'text-red-600' : 'text-green-600'
                    }`}
                  >
                    {t.direction === 'debit' ? '−' : '+'} {formatMoney(t.amount)}
                  </td>
                  <td className="px-4 py-2 text-right text-neutral-500">{formatMoney(t.balance_after)}</td>
                </tr>
              ))}
              {transactions.length === 0 && (
                <tr>
                  <td colSpan={4} className="px-4 py-6 text-center text-neutral-400">
                    Aucun mouvement pour le moment.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      <div className="mt-6">
        <h2 className="font-display text-lg font-semibold">Mes demandes de retrait</h2>
        <div className="mt-3 overflow-x-auto rounded-2xl border border-neutral-200 bg-white">
          <table className="w-full text-sm">
            <thead className="bg-neutral-50 text-left text-neutral-500">
              <tr>
                <th className="px-4 py-2">Référence</th>
                <th className="px-4 py-2">Date</th>
                <th className="px-4 py-2">Montant</th>
                <th className="px-4 py-2">Versement</th>
                <th className="px-4 py-2">Statut</th>
              </tr>
            </thead>
            <tbody>
              {withdrawals.map((w) => (
                <tr key={w.id} className="border-t border-neutral-100">
                  <td className="px-4 py-2 font-mono text-xs">{w.reference}</td>
                  <td className="px-4 py-2 text-neutral-500">{formatDate(w.created_at)}</td>
                  <td className="px-4 py-2 font-medium">{formatMoney(w.amount)}</td>
                  <td className="px-4 py-2">
                    {w.method_label || w.method}
                    <span className="block text-xs text-neutral-400">{w.account_number}</span>
                  </td>
                  <td className="px-4 py-2">
                    <span className={`rounded-full px-2 py-0.5 text-xs ${statusClasses[w.status] || ''}`}>
                      {w.status === 'paid' ? 'Payé' : statusLabels[w.status] || w.status}
                    </span>
                    {w.note && <span className="block text-xs text-neutral-400">{w.note}</span>}
                  </td>
                </tr>
              ))}
              {withdrawals.length === 0 && (
                <tr>
                  <td colSpan={5} className="px-4 py-6 text-center text-neutral-400">
                    Aucune demande de retrait.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}
