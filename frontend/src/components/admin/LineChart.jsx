/**
 * Petite courbe d'évolution en SVG pur : évite d'ajouter une librairie de
 * graphiques pour un seul écran.
 *
 * data : [{ date: '2026-08-01', value: 125000 }, …]
 */
export default function LineChart({ data = [], color = '#f5573b', height = 160, label = '' }) {
  if (!data.length) {
    return (
      <div className="flex h-40 items-center justify-center text-sm text-neutral-400">
        Aucune donnée sur la période.
      </div>
    )
  }

  const width = 640
  const padding = { top: 12, right: 12, bottom: 22, left: 12 }
  const innerW = width - padding.left - padding.right
  const innerH = height - padding.top - padding.bottom

  const values = data.map((d) => Number(d.value) || 0)
  const max = Math.max(...values, 1)
  const min = Math.min(...values, 0)
  const span = max - min || 1

  const x = (i) => padding.left + (data.length === 1 ? innerW / 2 : (i * innerW) / (data.length - 1))
  const y = (v) => padding.top + innerH - ((v - min) / span) * innerH

  const line = values.map((v, i) => `${i === 0 ? 'M' : 'L'} ${x(i).toFixed(1)} ${y(v).toFixed(1)}`).join(' ')
  const area = `${line} L ${x(values.length - 1).toFixed(1)} ${padding.top + innerH} L ${x(0).toFixed(1)} ${
    padding.top + innerH
  } Z`

  const last = values[values.length - 1]
  const first = values[0]
  const trend = last - first

  // On n'affiche que quelques dates pour ne pas surcharger l'axe.
  const tickStep = Math.max(1, Math.ceil(data.length / 5))

  return (
    <div>
      <div className="flex items-baseline justify-between">
        <p className="text-sm text-neutral-500">{label}</p>
        <p className={`text-xs font-medium ${trend >= 0 ? 'text-green-600' : 'text-red-600'}`}>
          {trend >= 0 ? '▲' : '▼'} {Math.abs(trend).toLocaleString('fr-FR')} FCFA sur la période
        </p>
      </div>

      <svg viewBox={`0 0 ${width} ${height}`} className="mt-2 w-full" role="img" aria-label={label}>
        <defs>
          <linearGradient id="chartFill" x1="0" x2="0" y1="0" y2="1">
            <stop offset="0%" stopColor={color} stopOpacity="0.25" />
            <stop offset="100%" stopColor={color} stopOpacity="0" />
          </linearGradient>
        </defs>

        <line
          x1={padding.left}
          x2={width - padding.right}
          y1={padding.top + innerH}
          y2={padding.top + innerH}
          stroke="#e5e5e5"
        />

        <path d={area} fill="url(#chartFill)" />
        <path d={line} fill="none" stroke={color} strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" />
        <circle cx={x(values.length - 1)} cy={y(last)} r="3.5" fill={color} />

        {data.map((d, i) =>
          i % tickStep === 0 || i === data.length - 1 ? (
            <text
              key={d.date}
              x={x(i)}
              y={height - 6}
              textAnchor="middle"
              className="fill-neutral-400"
              style={{ fontSize: 10 }}
            >
              {new Date(d.date).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' })}
            </text>
          ) : null
        )}
      </svg>
    </div>
  )
}
