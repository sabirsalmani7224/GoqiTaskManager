import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext.jsx'
import ErrorBanner from '../components/ErrorBanner.jsx'
import Field from '../components/Field.jsx'
import logo from '../assets/goqii-logo.jpg'
import { validateRegistration } from '../lib/validateTask.js'

export default function RegisterPage() {
  const { register } = useAuth()
  const navigate = useNavigate()
  const [values, setValues] = useState({ name: '', email: '', password: '' })
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  const update = (field) => (e) => {
    setValues((v) => ({ ...v, [field]: e.target.value }))
    setErrors((errs) => ({ ...errs, [field]: undefined }))
  }

  async function handleSubmit(e) {
    e.preventDefault()
    const clientErrors = validateRegistration(values)
    setErrors(clientErrors)
    if (Object.keys(clientErrors).length) return

    setSubmitting(true)
    setError(null)
    try {
      await register(values.name.trim(), values.email.trim(), values.password)
      navigate('/', { replace: true })
    } catch (err) {
      if (err.status === 422) setErrors(err.details)
      setError(err.status === 422 ? null : err)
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
        <h1>Create account</h1>
        <ErrorBanner error={error} />
        <Field label="Name" error={errors.name}>
          {(p) => <input {...p} autoComplete="name" value={values.name} onChange={update('name')} autoFocus />}
        </Field>
        <Field label="Email" error={errors.email}>
          {(p) => <input {...p} type="email" autoComplete="email" value={values.email} onChange={update('email')} />}
        </Field>
        <Field label="Password" error={errors.password} hint="8+ characters, with a letter and a number">
          {(p) => (
            <input {...p} type="password" autoComplete="new-password" value={values.password} onChange={update('password')} />
          )}
        </Field>
        <button type="submit" className="btn btn--primary btn--block" disabled={submitting}>
          {submitting ? 'Creating account…' : 'Create account'}
        </button>
        <p className="auth-card__foot">
          Already registered? <Link to="/login">Log in</Link>
        </p>
      </form>
    </div>
  )
}
