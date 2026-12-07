import { useState } from 'react'
import { useOutletContext, useSearchParams } from 'react-router-dom'
import { taskApi } from '../api/client.js'
import { useAuth } from '../auth/AuthContext.jsx'
import ErrorBanner from '../components/ErrorBanner.jsx'
import Icon from '../components/Icon.jsx'
import Pagination from '../components/Pagination.jsx'
import Spinner from '../components/Spinner.jsx'
import TaskForm from '../components/TaskForm.jsx'
import TaskList from '../components/TaskList.jsx'
import { useAdminUsers } from '../lib/useAdminUsers.js'
import { useTasks } from '../lib/useTasks.js'
import { STATUSES } from '../lib/validateTask.js'

const PER_PAGE = 10
const TABS = [{ value: '', label: 'All' }, ...STATUSES]

export default function TasksPage() {
  const { user, isAdmin } = useAuth()
  const { openTaskForm, dataVersion } = useOutletContext()
  const users = useAdminUsers(isAdmin)

  // Filters live in the URL so they survive reloads and can be shared.
  const [params, setParams] = useSearchParams()
  const status = params.get('status') ?? ''
  const q = params.get('q') ?? ''
  const page = Math.max(1, Number(params.get('page')) || 1)
  const ownerFilter = isAdmin ? (params.get('owner') ?? '') : ''

  const { tasks, meta, loading, error, reload, replaceTask } = useTasks({
    status,
    page,
    perPage: PER_PAGE,
    userId: ownerFilter,
    q,
    refreshKey: dataVersion,
  })

  const [editing, setEditing] = useState(null)
  const [busyIds, setBusyIds] = useState(() => new Set())
  const [actionError, setActionError] = useState(null)

  function setFilter(changes) {
    const next = new URLSearchParams(params)
    for (const [key, value] of Object.entries(changes)) {
      if (value === '' || value === null || value === undefined) next.delete(key)
      else next.set(key, String(value))
    }
    setParams(next)
  }

  function markBusy(id, busy) {
    setBusyIds((prev) => {
      const next = new Set(prev)
      if (busy) next.add(id)
      else next.delete(id)
      return next
    })
  }

  async function handleStatusChange(task, newStatus) {
    markBusy(task.id, true)
    setActionError(null)
    try {
      const res = await taskApi.setStatus(task.id, newStatus)
      // Counts change, and with a status filter the row may leave this page.
      if (status && status !== newStatus) reload()
      else {
        replaceTask(res.data)
        reload()
      }
    } catch (err) {
      setActionError(err)
    } finally {
      markBusy(task.id, false)
    }
  }

  async function handleDelete(task) {
    if (!window.confirm(`Delete "${task.title}"? This cannot be undone.`)) return
    markBusy(task.id, true)
    setActionError(null)
    try {
      await taskApi.remove(task.id)
      // Step back a page if we just deleted the last item on it.
      if (tasks.length === 1 && page > 1) setFilter({ page: page - 1 })
      else reload()
    } catch (err) {
      setActionError(err)
    } finally {
      markBusy(task.id, false)
    }
  }

  async function handleSave(payload) {
    const res = await taskApi.update(editing.id, payload)
    setEditing(null)
    replaceTask(res.data)
    reload()
  }

  const counts = meta?.status_counts
  const countFor = (value) =>
    counts ? (value ? counts[value] : counts.todo + counts['in-progress'] + counts.done) : null
  const ownerName = users?.find((u) => String(u.id) === ownerFilter)?.name

  return (
    <section>
      <div className="page-head">
        <div>
          <h1>Tasks</h1>
          <p className="page-head__sub">
            {isAdmin
              ? ownerName
                ? `${ownerName}’s tasks`
                : 'Everyone’s tasks — as an admin you can manage all of them'
              : 'Your tasks'}
          </p>
        </div>
        <button type="button" className="btn btn--soft" onClick={openTaskForm}>
          <Icon name="plus" size={18} strokeWidth={2} />
          Add a task
        </button>
      </div>

      <div className="tabs-bar">
        <div className="tabs" role="tablist" aria-label="Filter by status">
          {TABS.map((t) => (
            <button
              key={t.value || 'all'}
              type="button"
              role="tab"
              aria-selected={status === t.value}
              className={status === t.value ? 'tab is-active' : 'tab'}
              onClick={() => setFilter({ status: t.value, page: null })}
            >
              {t.label}
              {countFor(t.value) !== null && <span className="tab__count">{countFor(t.value)}</span>}
            </button>
          ))}
        </div>

        {isAdmin && users && (
          <label className="select-inline">
            <Icon name="users" size={18} />
            <span className="visually-hidden">Owner</span>
            <select value={ownerFilter} onChange={(e) => setFilter({ owner: e.target.value, page: null })}>
              <option value="">Everyone</option>
              {users.map((u) => (
                <option key={u.id} value={u.id}>
                  {u.name}
                </option>
              ))}
            </select>
          </label>
        )}
      </div>

      {q && (
        <div className="filter-chip">
          <Icon name="search" size={16} />
          Results for “{q}”
          <button type="button" className="icon-btn icon-btn--sm" aria-label="Clear search" onClick={() => setFilter({ q: null, page: null })}>
            <Icon name="x" size={16} />
          </button>
        </div>
      )}

      <ErrorBanner error={actionError} onDismiss={() => setActionError(null)} />

      {error ? (
        <ErrorBanner error={error} onRetry={reload} />
      ) : loading && !meta ? (
        <Spinner label="Loading tasks…" />
      ) : tasks.length === 0 ? (
        <div className="empty-card">
          <span className="empty-card__icon">
            <Icon name="tasks" size={28} />
          </span>
          <h3>{q ? 'No matching tasks' : status ? 'Nothing here' : 'Nothing to do'}</h3>
          <p>
            {q
              ? 'Try a different search term.'
              : status
                ? 'No tasks with this status.'
                : 'You have no tasks. Press N, or use Quick task in the top bar, to add one.'}
          </p>
          {!q && (
            <button type="button" className="btn btn--primary" onClick={openTaskForm}>
              Add a task
            </button>
          )}
        </div>
      ) : (
        <div className={loading ? 'is-refreshing' : undefined} aria-busy={loading}>
          <TaskList
            tasks={tasks}
            showOwner={isAdmin}
            busyIds={busyIds}
            onStatusChange={handleStatusChange}
            onEdit={setEditing}
            onDelete={handleDelete}
          />
        </div>
      )}

      <Pagination meta={meta} disabled={loading} onPageChange={(p) => setFilter({ page: p === 1 ? null : p })} />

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
