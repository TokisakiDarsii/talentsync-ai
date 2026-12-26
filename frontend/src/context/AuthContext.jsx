import { createContext, useCallback, useContext, useEffect, useState } from 'react'
import { api, ensureCsrfCookie } from '../api/client'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)

  const refresh = useCallback(async () => {
    try {
      const { data } = await api.get('/user', { skipAuthExpired: true })
      setUser(data.data)
    } catch {
      setUser(null)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => { refresh() }, [refresh])

  useEffect(() => {
    const onExpired = () => {
      try { sessionStorage.setItem('recruitai_expired', '1') } catch { /* the redirect still happens */ }
      setUser(null)
    }
    window.addEventListener('auth:expired', onExpired)
    return () => window.removeEventListener('auth:expired', onExpired)
  }, [])

  const login = async (credentials) => {
    await ensureCsrfCookie()
    const { data } = await api.post('/login', credentials)
    setUser(data.data)
    return data.data
  }

  const register = async (payload) => {
    await ensureCsrfCookie()
    const { data } = await api.post('/register', payload)
    setUser(data.data)
    return data.data
  }

  const logout = async () => {
    await api.post('/logout')
    setUser(null)
  }

  return (
    <AuthContext.Provider value={{ user, loading, login, register, logout, refresh }}>
      {children}
    </AuthContext.Provider>
  )
}

export const useAuth = () => useContext(AuthContext)