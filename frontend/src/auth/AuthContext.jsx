import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import {
  authApi,
  refreshSession,
  setAccessToken,
  setSessionExpiredHandler,
} from '../api/client.js'

const AuthContext = createContext(null)

/**
 * status: 'loading'       — trying to restore a session from the refresh cookie
 *         'authenticated' — user is set
 *         'anonymous'     — not logged in
 */
export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [status, setStatus] = useState('loading')
  const [notice, setNotice] = useState(null)

  const clearSession = useCallback((message = null) => {
    setAccessToken(null)
    setUser(null)
    setStatus('anonymous')
    setNotice(message)
  }, [])

  // Restore the session on first load (access token is memory-only).
  useEffect(() => {
    let cancelled = false
    refreshSession().then((session) => {
      if (cancelled) return
      if (session) {
        setUser(session.user)
        setStatus('authenticated')
      } else {
        setStatus('anonymous')
      }
    })
    return () => {
      cancelled = true
    }
  }, [])

  // Any API call that gets a 401 it can't recover from ends the session.
  useEffect(() => {
    setSessionExpiredHandler(() => clearSession('Your session has expired. Please log in again.'))
  }, [clearSession])

  const startSession = useCallback((session) => {
    setAccessToken(session.access_token)
    setUser(session.user)
    setStatus('authenticated')
    setNotice(null)
  }, [])

  const login = useCallback(
    async (email, password) => startSession(await authApi.login(email, password)),
    [startSession],
  )

  const register = useCallback(
    async (name, email, password) => startSession(await authApi.register(name, email, password)),
    [startSession],
  )

  const logout = useCallback(async () => {
    try {
      await authApi.logout()
    } finally {
      clearSession()
    }
  }, [clearSession])

  const value = useMemo(
    () => ({
      user,
      status,
      notice,
      isAdmin: user?.role === 'admin',
      login,
      register,
      logout,
    }),
    [user, status, notice, login, register, logout],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth() {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth must be used inside <AuthProvider>')
  return ctx
}
