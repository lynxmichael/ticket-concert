import { createContext, useContext, useEffect, useMemo, useState } from 'react'
import api from '../services/api'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    const token = localStorage.getItem('admin_token')
    if (!token) {
      setLoading(false)
      return
    }
    api
      .get('/admin/me')
      .then((res) => setUser(res.data))
      .catch(() => localStorage.removeItem('admin_token'))
      .finally(() => setLoading(false))
  }, [])

  async function login(email, password) {
    const res = await api.post('/admin/login', { email, password })
    localStorage.setItem('admin_token', res.data.token)
    setUser(res.data.user)
    return res.data.user
  }

  async function logout() {
    try {
      await api.post('/admin/logout')
    } catch {
      // on efface quand même le token localement
    }
    localStorage.removeItem('admin_token')
    setUser(null)
  }

  // Rafraîchit le profil (utile après une demande de retrait qui modifie le solde).
  async function refresh() {
    const res = await api.get('/admin/me')
    setUser(res.data)
    return res.data
  }

  const value = useMemo(
    () => ({
      user,
      loading,
      login,
      logout,
      refresh,
      isSuperAdmin: user?.role === 'superadmin',
      isArtist: user?.role === 'artist',
      isStaff: user?.role === 'staff',
    }),
    [user, loading]
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  return useContext(AuthContext)
}
