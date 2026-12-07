import { useCallback, useEffect, useState } from 'react'
import { Link, useOutletContext } from 'react-router-dom'
import { dashboardApi, taskApi } from '../api/client.js'
import { useAuth } from '../auth/AuthContext.jsx'
import ErrorBanner from '../components/ErrorBanner.jsx'
import Icon from '../components/Icon.jsx'
import Spinner from '../components/Spinner.jsx'
import TaskForm from '../components/TaskForm.jsx'
import TaskList from '../components/TaskList.jsx'
import { greeting, localDateString, timeAgo, weekdayShort } from '../lib/dates.js'
import { useAdminUsers } from '../lib/useAdminUsers.js'
import { statusLabel } from '../lib/validateTask.js'

const STATS = [
  { key: 'open', label: 'Open', icon: 'circleDot', link: '/tasks' },
  { key: 'due_today', label: 'Due today', icon: 'calendarCheck', link: '/tasks' },
  { key: 'late', label: 'Late', icon: 'alert', link: '/tasks', danger: true },
  { key: 'done_this_week', label: 'Done this week', icon: 'checkCircle', link: '/tasks?status=done' },
]

export default function HomePage() {
  const { user, isAdmin } = useAuth()
  const { openTaskForm, dataVersion } = useOutletContext()
  const users = useAdminUsers(isAdmin)
  // Captured once per visit so greeting/date/"today" stay consistent across re-renders.
  const [now] = useState(() => new Date())
  const today = localDateString(now)

  const [state, setState] = useState({ data: null, error: null })
  const [version, setVersion] = useState(0)
  const [busyIds, setBusyIds] = useState(() => new Set())
  const [editing, setEditing] = useState(null)
  const [actionError, setActionError] = useState(null)
  const reload = useCallback(() => setVersion((v) => v + 1), [])

  useEffect(() => {
    const controller = new AbortController()
    dashboardApi
      .get(today, controller.signal)
      .then((res) => setState({ data: res.data, error: null }))
      .catch((err) => err.name !== 'AbortError' && setState((s) => ({ ...s, error: err })))
    return () => controller.abort()
  }, [today, version, dataVersion])

  async function handleStatusChange(task, status) {
    setBusyIds((s) => new Set(s).add(task.id))
    setActionError(null)
    try {
      await taskApi.setStatus(task.id, status)
      reload()
    } catch (err) {
      setActionError(err)
    } finally {
      setBusyIds((s) => {
        const next = new Set(s)
        next.delete(task.id)
        return next
      })
    }
  }

  async function handleSave(payload) {
    await taskApi.update(editing.id, payload)
    setEditing(null)
    reload()
  }

  const { data, error } = state
  const firstName = user.name.split(' ')[0]
  const longDate = now.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' })

  return (
    <section>
      <div className="page-head">
        <div>
          <h1>
            {greeting(now)}, {firstName}
          </h1>
          <p className="page-head__sub">{longDate}</p>
        </div>
        <button type="button" className="btn btn--soft" onClick={openTaskForm}>
          <Icon name="plus" size={18} strokeWidth={2} />
          Add a task
        </button>
      </div>

      {error && <ErrorBanner error={error} onRetry={reload} />}
      <ErrorBanner error={actionError} onDismiss={() => setActionError(null)} />

      {!data && !error && <Spinner label="Loading your day…" />}

      {data && (
        <>
          <div className="stats">
            {STATS.map((s) => {
              const value = data.counts[s.key]
              const alert = s.danger && value > 0
              return (
                <Link key={s.key} to={s.link} className={alert ? 'stat stat--alert' : 'stat'}>
                  <span className="stat__label">
                    <Icon name={s.icon} size={18} />
                    {s.label}
                  </span>
                  <span className="stat__value">
                    {alert && <Icon name="alert" size={24} />}
                    {value}
                  </span>
                </Link>
              )
            })}
          </div>

          <div className="home-grid">
            <div>
              <div className="section-head">
                <h2>Focus</h2>
                <Link to="/tasks" className="link">
                  All my tasks
                </Link>
              </div>
              {data.focus.length === 0 ? (
                <div className="empty-card">
                  <span className="empty-card__icon">
                    <Icon name="calendarCheck" size={28} />
                  </span>
                  <h3>Nothing due today or tomorrow</h3>
                  <p>Nothing is late either. Pick something up from your task list.</p>
                </div>
              ) : (
                <div className="card card--flush">
                  <TaskList
                    tasks={data.focus}
                    compact
                    busyIds={busyIds}
                    onStatusChange={handleStatusChange}
                    onEdit={setEditing}
                    onDelete={() => {}}
                  />
                </div>
              )}
            </div>

            <div>
              <div className="section-head">
                <h2>Recently updated</h2>
                <Link to="/tasks" className="link">
                  All tasks
                </Link>
              </div>
              {data.recent.length === 0 ? (
                <div className="empty-card empty-card--small">
                  <p>No tasks yet.</p>
                </div>
              ) : (
                <ul className="recent">
                  {data.recent.map((t) => (
                    <li key={t.id}>
                      <button type="button" className={`recent__card recent__card--${t.status}`} onClick={() => setEditing(t)}>
                        <span className="recent__title">{t.title}</span>
                        <span className="recent__meta">
                          <span className={`pill pill--status-${t.status}`}>{statusLabel(t.status)}</span>
                          <span>Updated {timeAgo(t.updated_at)}</span>
                        </span>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </div>

          <h2 className="section-title">This week</h2>
          <div className="week">
            {(() => {
              const max = Math.max(1, ...data.week.map((d) => d.count))
              return data.week.map((d, i) => (
                <div
                  key={d.date}
                  className={i === 0 ? 'week__day is-today' : 'week__day'}
                  aria-label={`${i === 0 ? 'Today' : weekdayShort(d.date)}: ${d.count} task${d.count === 1 ? '' : 's'} due`}
                >
                  <span className="week__label">{i === 0 ? 'Today' : weekdayShort(d.date)}</span>
                  <span className="week__bar" aria-hidden="true">
                    <span style={{ height: `${(d.count / max) * 100}%` }} />
                  </span>
                  <span className="week__count">{d.count}</span>
                </div>
              ))
            })()}
          </div>
        </>
      )}

      {editing && (
        <TaskForm
          task={editing}
          users={isAdmin ? users : null}
          currentUserId={user.id}
          onSubmit={handleSave}
          onCancel={() => setEditing(null)}
        />
      )}
    </section>
  )
}
