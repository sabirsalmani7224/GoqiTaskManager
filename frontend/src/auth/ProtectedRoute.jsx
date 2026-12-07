import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from './AuthContext.jsx'
import Spinner from '../components/Spinner.jsx'

/**
 * Guards child routes.
 *  - Logged out => redirect to /login (remembering where they were going).
 *  - adminOnly and not an admin => redirect home.
 *
 * This is a UX convenience only: the API enforces the same rules (401/403),
 * so hiding UI is never the security boundary.
 */
export default function ProtectedRoute({ adminOnly = false }) {
  const { status, isAdmin } = useAuth()
  const location = useLocation()

  if (status === 'loading') return <Spinner label="Restoring session…" />
  if (status !== 'authenticated') {
    return <Navigate to="/login" replace state={{ from: location }} />
  }
  if (adminOnly && !isAdmin) return <Navigate to="/" replace />

  return <Outlet />
}

/** Wrap /login and /register so logged-in users skip them. */
export function GuestRoute() {
  const { status } = useAuth()
  if (status === 'loading') return <Spinner label="Restoring session…" />
  if (status === 'authenticated') return <Navigate to="/" replace />
  return <Outlet />
}
