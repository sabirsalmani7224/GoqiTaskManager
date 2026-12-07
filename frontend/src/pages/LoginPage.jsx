import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext.jsx'
import ErrorBanner from '../components/ErrorBanner.jsx'
import Field from '../components/Field.jsx'
import logo from '../assets/goqii-logo.jpg'

export default function LoginPage() {
  const { login, notice } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  async function handleSubmit(e) {
    e.preventDefault()
    const clientErrors = {}
    if (!email.trim()) clientErrors.email = 'Email is required'
    if (!password) clientErrors.password = 'Password is required'
    setErrors(clientErrors)
    if (Object.keys(clientErrors).length) return

    setSubmitting(true)
    setError(null)
    try {
      await login(email.trim(), password)
      // Send them back to the page they originally asked for.
      navigate(location.state?.from?.pathname ?? '/', { replace: true })
    } catch (err) {
      setError(err)
      setSubmitting(false)
    }
  }

  return (
    <div className="auth-page">
      <form className="card auth-card" onSubmit={handleSubmit} noValidate>
        <div className="auth-card__brand">
          <img src={logo} alt="GOQii" />
          <span>Tasks</span>
        </div>
        <h1>Log in</h1>
        {notice && !error && <div className="banner banner--info">{notice}</div>}
        <ErrorBanner error={error} />
        <Field label="Email" error={errors.email}>
          {(p) => (
            <input {...p} type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} autoFocus />
          )}
        </Field>
        <Field label="Password" error={errors.password}>
          {(p) => (
            <input
              {...p}
              type="password"
              autoComplete="current-password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
            />
          )}
        </Field>
        <button type="submit" className="btn btn--primary btn--block" disabled={submitting}>
          {submitting ? 'Logging in…' : 'Log in'}
        </button>
        <p className="auth-card__foot">
          No account? <Link to="/register">Create one</Link>
        </p>
      </form>
    </div>
  )
}
