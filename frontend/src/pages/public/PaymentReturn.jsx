import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import api from '../../services/api'

function ticketCode(ticket) {
  return typeof ticket === 'string' ? ticket : ticket.code
}

function ticketDownloadUrl(ticket) {
  const code = ticketCode(ticket)

  return typeof ticket === 'object' && ticket.download_url
    ? ticket.download_url
    : `${api.defaults.baseURL}/tickets/${code}/pdf`
}

export default function PaymentReturn() {
  const { orderRef } = useParams()
  const [status, setStatus] = useState('checking')
  const [tickets, setTickets] = useState([])

  useEffect(() => {
    let attempts = 0

    async function poll() {
      attempts += 1
      try {
        const res = await api.get(`/payments/return/${orderRef}`)
        if (res.data.status === 'paid') {
          setStatus('paid')
          setTickets(res.data.tickets)
          return
        }
        if (res.data.status === 'failed' || res.data.status === 'cancelled') {
          setStatus('failed')
          return
        }
        if (attempts < 8) {
          setTimeout(poll, 2500)
        } else {
          setStatus('pending')
        }
      } catch {
        setStatus('failed')
      }
    }

    poll()
  }, [orderRef])

  return (
    <div className="mx-auto max-w-lg px-4 py-16 text-center">
      {status === 'checking' && (
        <>
          <div className="mx-auto h-10 w-10 animate-spin rounded-full border-4 border-neutral-200 border-t-accent" />
          <p className="mt-4 text-neutral-500">Vérification du paiement…</p>
        </>
      )}

      {status === 'paid' && (
        <>
          <p className="text-5xl">✅</p>
          <h1 className="mt-4 font-display text-2xl font-bold">Paiement confirmé !</h1>
          <p className="mt-2 text-neutral-500">Vos billets ont aussi été envoyés par email.</p>
          <div className="mt-6 space-y-3">
            {tickets.map((ticket, index) => {
              const code = ticketCode(ticket)

              return (
              <a
                key={code}
                // On réutilise la baseURL de l'instance axios (services/api.js) au lieu de lire
                // import.meta.env.VITE_API_URL directement : sans fichier frontend/.env, cette
                // variable vaut `undefined` et le lien devenait littéralement
                // "undefined/tickets/CODE/pdf" (téléchargement du billet cassé).
                href={ticketDownloadUrl(ticket)}
                target="_blank"
                rel="noopener noreferrer"
                className="block rounded-lg border border-neutral-200 px-4 py-3 text-sm hover:border-accent"
              >
                Voir / télécharger le billet {code}
              </a>
              )
            })}
          </div>
        </>
      )}

      {status === 'pending' && (
        <>
          <p className="text-5xl">⏳</p>
          <h1 className="mt-4 font-display text-2xl font-bold">Paiement en cours de traitement</h1>
          <p className="mt-2 text-neutral-500">
            Ça arrive parfois avec Mobile Money. Vous recevrez vos billets par email dès la confirmation.
          </p>
        </>
      )}

      {status === 'failed' && (
        <>
          <p className="text-5xl">❌</p>
          <h1 className="mt-4 font-display text-2xl font-bold">Paiement non abouti</h1>
          <p className="mt-2 text-neutral-500">Vous pouvez réessayer votre réservation.</p>
          <Link to="/" className="mt-6 inline-block rounded-full bg-ink px-6 py-2.5 text-white">
            Retour aux événements
          </Link>
        </>
      )}
    </div>
  )
}
