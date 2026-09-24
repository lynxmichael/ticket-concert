import { Navigate, Route, Routes } from 'react-router-dom'
import Navbar from './components/Navbar.jsx'
import ProtectedRoute from './components/ProtectedRoute.jsx'
import AdminLayout from './components/admin/AdminLayout.jsx'
import { useAuth } from './context/AuthContext.jsx'

import Home from './pages/public/Home.jsx'
import EventDetail from './pages/public/EventDetail.jsx'
import DemoPayment from './pages/public/DemoPayment.jsx'
import PaymentReturn from './pages/public/PaymentReturn.jsx'

import Login from './pages/admin/Login.jsx'
import Dashboard from './pages/admin/Dashboard.jsx'
import Events from './pages/admin/Events.jsx'
import EventForm from './pages/admin/EventForm.jsx'
import Orders from './pages/admin/Orders.jsx'
import Scanner from './pages/admin/Scanner.jsx'
import Wallet from './pages/admin/Wallet.jsx'
import Agents from './pages/admin/Agents.jsx'

import Artists from './pages/superadmin/Artists.jsx'
import ArtistDetail from './pages/superadmin/ArtistDetail.jsx'
import Withdrawals from './pages/superadmin/Withdrawals.jsx'

function PublicLayout({ children }) {
  return (
    <>
      <Navbar />
      {children}
    </>
  )
}

/**
 * Le tableau de bord appelle /admin/dashboard, route fermée au rôle `staff`.
 * Un agent qui atterrit sur /admin verrait donc une page en erreur : on
 * l'envoie directement là où il a effectivement quelque chose à faire.
 */
function AdminHome() {
  const { user } = useAuth()

  if (user?.role === 'staff') {
    return <Navigate to="/admin/scanner" replace />
  }

  return <Dashboard />
}

export default function App() {
  return (
    <Routes>
      {/* Site public */}
      <Route path="/" element={<PublicLayout><Home /></PublicLayout>} />
      <Route path="/evenements/:slug" element={<PublicLayout><EventDetail /></PublicLayout>} />
      <Route path="/paiement/demo/:orderRef" element={<PublicLayout><DemoPayment /></PublicLayout>} />
      <Route path="/paiement/retour/:orderRef" element={<PublicLayout><PaymentReturn /></PublicLayout>} />

      {/* Back-office */}
      <Route path="/admin/login" element={<Login />} />
      <Route
        path="/admin"
        element={
          <ProtectedRoute>
            <AdminLayout />
          </ProtectedRoute>
        }
      >
        <Route index element={<AdminHome />} />

        {/* Le scanner est la seule page commune à tous les rôles. */}
        <Route path="scanner" element={<Scanner />} />

        <Route
          path="events"
          element={
            <ProtectedRoute roles={['artist', 'superadmin']}>
              <Events />
            </ProtectedRoute>
          }
        />
        <Route
          path="events/:id"
          element={
            <ProtectedRoute roles={['artist', 'superadmin']}>
              <EventForm />
            </ProtectedRoute>
          }
        />
        <Route
          path="orders"
          element={
            <ProtectedRoute roles={['artist', 'superadmin']}>
              <Orders />
            </ProtectedRoute>
          }
        />

        {/*
          Portefeuille : artiste (sa part sur les ventes) et superadmin
          (les commissions de la plateforme). Le contenu s'adapte au rôle.
        */}
        <Route
          path="portefeuille"
          element={
            <ProtectedRoute roles={['artist', 'superadmin']}>
              <Wallet />
            </ProtectedRoute>
          }
        />

        {/* Chaque artiste crée et gère ses propres agents de contrôle. */}
        <Route
          path="agents"
          element={
            <ProtectedRoute roles={['artist']}>
              <Agents />
            </ProtectedRoute>
          }
        />

        {/* Administration de la plateforme */}
        <Route
          path="artistes"
          element={
            <ProtectedRoute roles={['superadmin']}>
              <Artists />
            </ProtectedRoute>
          }
        />
        <Route
          path="artistes/:id"
          element={
            <ProtectedRoute roles={['superadmin']}>
              <ArtistDetail />
            </ProtectedRoute>
          }
        />
        <Route
          path="retraits"
          element={
            <ProtectedRoute roles={['superadmin']}>
              <Withdrawals />
            </ProtectedRoute>
          }
        />
      </Route>
    </Routes>
  )
}
