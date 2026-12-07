import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { adminApi } from '../api/client.js'
import Avatar from '../components/Avatar.jsx'
import ErrorBanner from '../components/ErrorBanner.jsx'
import Icon from '../components/Icon.jsx'
import Spinner from '../components/Spinner.jsx'
import { timeAgo } from '../lib/dates.js'

const ACTION_LABELS = {
  'task.create': 'created a task for',
  'task.update': 'updated a task of',
  'task.delete': 'deleted a task of',
}

export default function AdminPage() {
  const [tab, setTab] = useState('people')
  const [query, setQuery] = useState('')
  const [stats, setStats] = useState(null)
  const [logs, setLogs] = useState(null)
  const [error, setError] = useState(null)
  const [version, setVersion] = useState(0)
  const reload = useCallback(() => {
    setError(null)
    setVersion((v) => v + 1)
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    Promise.all([adminApi.stats(controller.signal), adminApi.auditLogs(controller.signal)])
      .then(([s, l]) => {
        setStats(s.data)
        setLogs(l.data)
      })
      .catch((err) => err.name !== 'AbortError' && setError(err))
    return () => controller.abort()
  }, [version])

  const userName = (id) => stats?.find((u) => u.user_id === id)?.name ?? `user #${id}`
  const needle = query.trim().toLowerCase()
  const people = (stats ?? []).filter(
    (u) => !needle || u.name.toLowerCase().includes(needle) || u.email.toLowerCase().includes(needle),
  )

  return (
    <section>
      <div className="page-head">
        <div>
          <h1>Admin console</h1>
          <p className="page-head__sub">Workload per person, and a log of changes admins made to other people’s tasks.</p>
        </div>
      </div>

      <div className="tabs-bar">
        <div className="tabs" role="tablist" aria-label="Admin sections">
          <button
            type="button"
            role="tab"
            aria-selected={tab === 'people'}
            className={tab === 'people' ? 'tab is-active' : 'tab'}
            onClick={() => setTab('people')}
          >
            <Icon name="users" size={18} />
            People
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={tab === 'activity'}
            className={tab === 'activity' ? 'tab is-active' : 'tab'}
            onClick={() => setTab('activity')}
          >
            <Icon name="activity" size={18} />
            Activity
            {logs && <span className="tab__count">{logs.length}</span>}
          </button>
        </div>
      </div>

      {error && <ErrorBanner error={error} onRetry={reload} />}
      {!error && (!stats || !logs) && <Spinner label="Loading admin data…" />}

      {stats && logs && tab === 'people' && (
        <>
          <label className="input-icon">
            <Icon name="search" size={18} />
            <span className="visually-hidden">Search people</span>
            <input
              type="search"
              placeholder="Search by name or email"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
            />
          </label>
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th scope="col">Person</th>
                  <th scope="col">Role</th>
                  <th scope="col" className="num">To do</th>
                  <th scope="col" className="num">In progress</th>
                  <th scope="col" className="num">Done</th>
                  <th scope="col" className="num">Total</th>
                  <th scope="col">
                    <span className="visually-hidden">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {people.map((row) => (
                  <tr key={row.user_id}>
                    <td>
                      <div className="person">
                        <Avatar name={row.name} />
                        <div>
                          <div className="person__name">{row.name}</div>
                          <div className="person__email">{row.email}</div>
                        </div>
                      </div>
                    </td>
                    <td>
                      {row.role === 'admin' ? (
                        <span className="pill pill--teal">
                          <Icon name="shield" size={14} /> Admin
                        </span>
                      ) : (
                        'User'
                      )}
                    </td>
                    <td className="num">{row.todo}</td>
                    <td className="num">{row.in_progress}</td>
                    <td className="num">{row.done}</td>
                    <td className="num strong">{row.total}</td>
                    <td className="right">
                      <Link to={`/tasks?owner=${row.user_id}`} className="link">
                        View tasks
                      </Link>
                    </td>
                  </tr>
                ))}
                {people.length === 0 && (
                  <tr>
                    <td colSpan={7} className="muted center">
                      No one matches “{query}”.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </>
      )}

      {stats && logs && tab === 'activity' &&
        (logs.length === 0 ? (
          <div className="empty-card">
            <span className="empty-card__icon">
              <Icon name="activity" size={28} />
            </span>
            <h3>No admin activity yet</h3>
            <p>Changes an admin makes to someone else’s task will appear here.</p>
          </div>
        ) : (
          <ul className="activity">
            {logs.map((log) => {
              const when = `${log.created_at.replace(' ', 'T')}Z`
              const changed = log.details?.changes ? Object.keys(log.details.changes) : []
              return (
                <li key={log.id}>
                  <Avatar name={log.actor_name ?? '?'} size="sm" />
                  <div className="activity__body">
                    <span>
                      <strong>{log.actor_name ?? 'Deleted user'}</strong> {ACTION_LABELS[log.action] ?? log.action}{' '}
                      <strong>{userName(log.details?.owner_id)}</strong>
                      {log.details?.title ? ` — “${log.details.title}”` : ` — task #${log.entity_id}`}
                    </span>
                    {changed.length > 0 && <span className="muted small">Changed {changed.join(', ')}</span>}
                  </div>
                  <time dateTime={when} className="muted small" title={new Date(when).toLocaleString()}>
                    {timeAgo(when)}
                  </time>
                </li>
              )
            })}
          </ul>
        ))}
    </section>
  )
}
