import { Route, Routes } from 'react-router-dom'
import Navbar from './components/Navbar.jsx'
import ProtectedRoute from './components/ProtectedRoute.jsx'
import AdminLayout from './components/admin/AdminLayout.jsx'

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
        <Route index element={<Dashboard />} />
        <Route path="events" element={<Events />} />
        <Route path="events/:id" element={<EventForm />} />
        <Route path="orders" element={<Orders />} />
        <Route path="scanner" element={<Scanner />} />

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
