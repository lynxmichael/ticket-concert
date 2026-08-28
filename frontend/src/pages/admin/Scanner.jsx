import { useEffect, useRef, useState } from 'react'
import { Html5Qrcode } from 'html5-qrcode'
import api from '../../services/api'
import { errorMessage } from '../../services/format'

export default function Scanner() {
  const [manualCode, setManualCode] = useState('')
  const [result, setResult] = useState(null)
  const [scanning, setScanning] = useState(false)
  const [busy, setBusy] = useState(false)
  const [history, setHistory] = useState([])
  const scannerRef = useRef(null)
  const lastScanned = useRef(null)

  useEffect(() => {
    return () => {
      scannerRef.current?.stop().catch(() => {})
    }
  }, [])

  async function submitCode(code) {
    const cleaned = (code || '').trim()
    if (!cleaned || busy) return

    setBusy(true)
    try {
      const res = await api.post('/admin/checkin', { code: cleaned })
      setResult({ ...res.data })
      setHistory((h) => [{ code: cleaned, status: res.data.status, at: new Date() }, ...h].slice(0, 10))
    } catch (err) {
      const data = err.response?.data
      setResult({
        status: data?.status || 'invalid',
        message: errorMessage(err, 'Erreur réseau, vérifiez la connexion.'),
        ticket: data?.ticket,
      })
      setHistory((h) => [{ code: cleaned, status: data?.status || 'invalid', at: new Date() }, ...h].slice(0, 10))
    } finally {
      setBusy(false)
    }
  }

  async function startCamera() {
    setScanning(true)
    try {
      const scanner = new Html5Qrcode('reader')
      scannerRef.current = scanner
      await scanner.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: 250 },
        (decodedText) => {
          // Anti-rebond : un QR reste dans le champ plusieurs secondes.
          if (decodedText !== lastScanned.current) {
            lastScanned.current = decodedText
            submitCode(decodedText)
            setTimeout(() => {
              lastScanned.current = null
            }, 3000)
          }
        },
        () => {}
      )
    } catch {
      setResult({
        status: 'invalid',
        message:
          "Impossible d'accéder à la caméra. Sur mobile, le navigateur exige HTTPS (ou localhost) pour l'autoriser — utilisez la saisie manuelle en attendant.",
      })
      setScanning(false)
    }
  }

  async function stopCamera() {
    await scannerRef.current?.stop().catch(() => {})
    setScanning(false)
  }

  function handleManualSubmit(e) {
    e.preventDefault()
    submitCode(manualCode)
    setManualCode('')
  }

  const badge =
    result?.status === 'valid'
      ? 'bg-green-100 text-green-800'
      : result?.status === 'already_used'
        ? 'bg-amber-100 text-amber-800'
        : 'bg-red-100 text-red-800'

  return (
    <div className="max-w-md">
      <h1 className="font-display text-2xl font-bold">Scanner (check-in)</h1>
      <p className="mt-1 text-sm text-neutral-500">
        Scannez le QR code du billet ou saisissez son code. La casse, les tirets et les espaces
        n&apos;ont pas d&apos;importance.
      </p>

      <div className="mt-6 rounded-2xl border border-neutral-200 bg-white p-4">
        <div id="reader" className="overflow-hidden rounded-lg" />
        {!scanning ? (
          <button
            onClick={startCamera}
            className="mt-4 w-full rounded-full bg-ink py-2.5 text-sm font-medium text-white"
          >
            Activer la caméra
          </button>
        ) : (
          <button
            onClick={stopCamera}
            className="mt-4 w-full rounded-full border border-neutral-300 py-2.5 text-sm"
          >
            Arrêter la caméra
          </button>
        )}
      </div>

      <form onSubmit={handleManualSubmit} className="mt-4 flex gap-2">
        <input
          value={manualCode}
          onChange={(e) => setManualCode(e.target.value)}
          placeholder="Code du billet"
          autoCapitalize="characters"
          autoCorrect="off"
          spellCheck="false"
          className="flex-1 rounded-lg border border-neutral-300 px-3 py-2 font-mono text-sm uppercase"
        />
        <button
          type="submit"
          disabled={busy}
          className="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
        >
          {busy ? '…' : 'Valider'}
        </button>
      </form>

      {result && (
        <div className={`mt-6 rounded-2xl p-4 ${badge}`}>
          <p className="font-display font-semibold">
            {result.status === 'valid'
              ? '✅ Accès autorisé'
              : result.status === 'already_used'
                ? '⚠️ Déjà scanné'
                : '❌ Refusé'}
          </p>
          <p className="mt-1 text-sm">{result.message}</p>
          {result.ticket && (
            <div className="mt-3 border-t border-black/10 pt-3 text-sm">
              <p className="font-medium">{result.ticket.buyer}</p>
              <p className="text-xs">
                {result.ticket.type} · {result.ticket.event}
              </p>
              <p className="mt-1 font-mono text-[11px] opacity-70">{result.ticket.code}</p>
            </div>
          )}
        </div>
      )}

      {history.length > 0 && (
        <div className="mt-6">
          <h2 className="text-sm font-medium text-neutral-500">Derniers scans</h2>
          <ul className="mt-2 space-y-1">
            {history.map((h, i) => (
              <li key={`${h.code}-${i}`} className="flex items-center justify-between text-xs">
                <span className="font-mono text-neutral-600">{h.code}</span>
                <span
                  className={
                    h.status === 'valid'
                      ? 'text-green-600'
                      : h.status === 'already_used'
                        ? 'text-amber-600'
                        : 'text-red-600'
                  }
                >
                  {h.at.toLocaleTimeString('fr-FR')}
                </span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  )
}
