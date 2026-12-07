// Date helpers. Due dates are plain calendar dates (YYYY-MM-DD), so they're
// compared as local dates, never through UTC timestamps.

export function localDateString(d = new Date()) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function parseLocal(isoDate) {
  const [y, m, d] = isoDate.split('-').map(Number)
  return new Date(y, m - 1, d)
}

function daysBetween(fromIso, toIso) {
  return Math.round((parseLocal(toIso) - parseLocal(fromIso)) / 86_400_000)
}

export function formatDate(isoDate, opts = { day: 'numeric', month: 'short' }) {
  if (!isoDate) return ''
  return parseLocal(isoDate).toLocaleDateString(undefined, opts)
}

/** "Today", "Tomorrow", "2 days late", "Fri", "12 Dec" … */
export function dueLabel(isoDate, today = localDateString()) {
  if (!isoDate) return null
  const diff = daysBetween(today, isoDate)
  if (diff === 0) return 'Today'
  if (diff === 1) return 'Tomorrow'
  if (diff === -1) return 'Yesterday'
  if (diff < -1) return `${-diff} days late`
  if (diff < 7) return parseLocal(isoDate).toLocaleDateString(undefined, { weekday: 'short' })
  const sameYear = isoDate.slice(0, 4) === today.slice(0, 4)
  return formatDate(isoDate, sameYear ? { day: 'numeric', month: 'short' } : { day: 'numeric', month: 'short', year: 'numeric' })
}

export function isOverdue(task, today = localDateString()) {
  return Boolean(task.due_date) && task.status !== 'done' && task.due_date < today
}

export function weekdayShort(isoDate) {
  return parseLocal(isoDate).toLocaleDateString(undefined, { weekday: 'short' })
}

/** "just now", "5 min ago", "3 hours ago", "yesterday", "4 days ago", "12 Nov". */
export function timeAgo(isoTimestamp) {
  if (!isoTimestamp) return ''
  const then = new Date(isoTimestamp)
  const secs = Math.round((Date.now() - then.getTime()) / 1000)
  if (secs < 60) return 'just now'
  const mins = Math.round(secs / 60)
  if (mins < 60) return `${mins} min ago`
  const hours = Math.round(mins / 60)
  if (hours < 24) return `${hours} hour${hours === 1 ? '' : 's'} ago`
  const days = daysBetween(localDateString(then), localDateString())
  if (days <= 1) return 'yesterday'
  if (days < 7) return `${days} days ago`
  return then.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
}

export function greeting(d = new Date()) {
  const h = d.getHours()
  if (h < 12) return 'Good morning'
  if (h < 17) return 'Good afternoon'
  return 'Good evening'
}
