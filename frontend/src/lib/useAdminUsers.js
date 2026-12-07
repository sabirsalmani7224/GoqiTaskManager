import { useEffect, useState } from 'react'
import { adminApi } from '../api/client.js'

// The user list changes rarely, so it's fetched once per page load and
// shared by every component that needs it (owner picker, owner filter).
let cache = null
let inflight = null

export function useAdminUsers(enabled) {
  const [users, setUsers] = useState(cache)

  useEffect(() => {
    if (!enabled || cache) return
    inflight ??= adminApi
      .users()
      .then((res) => (cache = res.data))
      .finally(() => {
        inflight = null
      })
    let active = true
    inflight.then((data) => active && setUsers(data)).catch(() => {})
    return () => {
      active = false
    }
  }, [enabled])

  return enabled ? users : null
}

export function clearAdminUsersCache() {
  cache = null
}
