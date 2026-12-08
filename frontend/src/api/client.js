// Thin fetch wrapper for the PHP API.
//
// - The access token lives only in this module's memory (not localStorage),
//   so an XSS payload can't just read a long-lived token out of storage.
//   After a page reload the session is restored via the HttpOnly refresh cookie.
// - On a 401 the client refreshes once (shared promise, so parallel requests
//   don't each trigger a refresh) and retries the original request.
// - If refreshing fails the session is over: onSessionExpired() fires and the
//   AuthProvider sends the user to the login page.

let accessToken = null
let refreshPromise = null
let onSessionExpired = () => {}

export class ApiError extends Error {
  constructor(status, message, details = {}) {
    super(message)
    this.status = status
    this.details = details
  }
}

export function setAccessToken(token) {
  accessToken = token
}

export function setSessionExpiredHandler(handler) {
  onSessionExpired = handler
}

async function send(path, { method = 'GET', body, query, signal } = {}) {
  const url = new URL(`/api${path}`, window.location.origin)
  for (const [key, value] of Object.entries(query ?? {})) {
    if (value !== undefined && value !== null && value !== '') url.searchParams.set(key, value)
  }

  const headers = { Accept: 'application/json' }
  if (body !== undefined) headers['Content-Type'] = 'application/json'
  if (accessToken) headers.Authorization = `Bearer ${accessToken}`

  let response
  try {
    response = await fetch(url, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
      credentials: 'same-origin',
      signal,
    })
  } catch (err) {
    if (err.name === 'AbortError') throw err
    throw new ApiError(0, 'Cannot reach the server. Check your connection and try again.')
  }

  if (response.status === 204) return { response, data: null }

  let data = null
  try {
    data = await response.json()
  } catch {
    // non-JSON body (e.g. proxy error page)
  }
  return { response, data }
}

function toError(response, data) {
  return new ApiError(
    response.status,
    data?.error?.message ?? `Request failed (${response.status})`,
    data?.error?.details ?? {},
  )
}

/** Exchange the refresh cookie for a new access token. Returns the payload or null. */
export function refreshSession() {
  if (!refreshPromise) {
    refreshPromise = send('/auth/refresh', { method: 'POST' })
      .then(({ response, data }) => {
        if (!response.ok) return null
        accessToken = data.access_token
        return data
      })
      .catch(() => null)
      .finally(() => {
        refreshPromise = null
      })
  }
  return refreshPromise
}

export async function api(path, options = {}) {
  let { response, data } = await send(path, options)

  const isAuthEndpoint = path.startsWith('/auth/')
  if (response.status === 401 && !isAuthEndpoint) {
    const refreshed = await refreshSession()
    if (!refreshed) {
      accessToken = null
      onSessionExpired()
      throw toError(response, data)
    }
    ;({ response, data } = await send(path, options))
  }

  if (!response.ok) throw toError(response, data)
  return data
}

// ---- Endpoint helpers -----------------------------------------------------

export const authApi = {
  login: (email, password) => api('/auth/login', { method: 'POST', body: { email, password } }),
  register: (name, email, password) =>
    api('/auth/register', { method: 'POST', body: { name, email, password } }),
  logout: () => api('/auth/logout', { method: 'POST' }),
}

export const taskApi = {
  list: (query, signal) => api('/tasks', { query, signal }),
  create: (task) => api('/tasks', { method: 'POST', body: task }),
  update: (id, task) => api(`/tasks/${id}`, { method: 'PUT', body: task }),
  setStatus: (id, status) => api(`/tasks/${id}`, { method: 'PATCH', body: { status } }),
  remove: (id) => api(`/tasks/${id}`, { method: 'DELETE' }),
}

export const dashboardApi = {
  // date = the browser's local calendar date, so "today" is the user's today.
  get: (date, signal) => api('/dashboard', { query: { date }, signal }),
}

export const aiApi = {
  // Returns proposed tasks only; the page creates the ones the user confirms via taskApi.create.
  plan: (message, history, date) => api('/ai/plan', { method: 'POST', body: { message, history, date } }),
}

export const adminApi = {
  users: (signal) => api('/admin/users', { signal }),
  stats: (signal) => api('/admin/stats', { signal }),
  auditLogs: (signal) => api('/admin/audit-logs', { signal }),
}
