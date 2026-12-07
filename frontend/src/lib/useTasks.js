import { useCallback, useEffect, useState } from 'react'
import { taskApi } from '../api/client.js'

/**
 * Loads one page of tasks for the given filters. Re-fetches whenever the
 * filters (or refreshKey) change, cancels stale requests (AbortController)
 * so a slow response can't overwrite a newer one, and exposes reload() for
 * after mutations.
 *
 * `loading` is derived: we're loading whenever the latest result belongs to
 * a different request key than the one currently wanted.
 */
export function useTasks({ status, page, perPage, userId, q, refreshKey = 0 }) {
  const [version, setVersion] = useState(0)
  const key = JSON.stringify([status, page, perPage, userId, q, refreshKey, version])
  const [result, setResult] = useState({ key: null, tasks: [], meta: null, error: null })

  useEffect(() => {
    const controller = new AbortController()
    taskApi
      .list({ status, page, per_page: perPage, user_id: userId, q }, controller.signal)
      .then((res) => setResult({ key, tasks: res.data, meta: res.meta, error: null }))
      .catch((err) => {
        if (err.name === 'AbortError') return
        setResult((r) => ({ ...r, key, error: err }))
      })
    return () => controller.abort()
  }, [key, status, page, perPage, userId, q])

  const reload = useCallback(() => setVersion((v) => v + 1), [])

  const replaceTask = useCallback((updated) => {
    setResult((r) => ({ ...r, tasks: r.tasks.map((t) => (t.id === updated.id ? updated : t)) }))
  }, [])

  return {
    tasks: result.tasks,
    meta: result.meta,
    error: result.error,
    loading: result.key !== key,
    reload,
    replaceTask,
  }
}
