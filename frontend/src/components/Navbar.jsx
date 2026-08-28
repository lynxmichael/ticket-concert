import { Link } from 'react-router-dom'

export default function Navbar() {
  return (
    <header className="border-b border-neutral-200 bg-white/80 backdrop-blur sticky top-0 z-10">
      <div className="mx-auto flex max-w-5xl items-center justify-between px-4 py-4">
        <Link to="/" className="font-display text-lg font-bold tracking-tight">
          🎟️ Billetterie<span className="text-accent">.</span>
        </Link>
        <Link to="/admin/login" className="text-sm text-neutral-500 hover:text-ink">
          Espace admin
        </Link>
      </div>
    </header>
  )
}
