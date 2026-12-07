// Client-side validation mirrors the server rules (backend/src/Validation/Validator.php)
// for instant feedback. The server still validates everything.

export const STATUSES = [
  { value: 'todo', label: 'To do' },
  { value: 'in-progress', label: 'In progress' },
  { value: 'done', label: 'Done' },
]

export const PRIORITIES = [
  { value: 'low', label: 'Low' },
  { value: 'medium', label: 'Medium' },
  { value: 'high', label: 'High' },
]

export const statusLabel = (v) => STATUSES.find((s) => s.value === v)?.label ?? v
export const priorityLabel = (v) => PRIORITIES.find((p) => p.value === v)?.label ?? v

export function validateTask(task) {
  const errors = {}
  const title = task.title.trim()
  if (!title) errors.title = 'Title is required'
  else if (title.length > 200) errors.title = 'Title must be at most 200 characters'

  if (task.description.length > 5000) errors.description = 'Description must be at most 5000 characters'
  if (!STATUSES.some((s) => s.value === task.status)) errors.status = 'Pick a status'
  if (!PRIORITIES.some((p) => p.value === task.priority)) errors.priority = 'Pick a priority'

  if (task.due_date && !/^\d{4}-\d{2}-\d{2}$/.test(task.due_date)) {
    errors.due_date = 'Use the YYYY-MM-DD format'
  }
  return errors
}

export function validateRegistration({ name, email, password }) {
  const errors = {}
  if (!name.trim()) errors.name = 'Name is required'
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())) errors.email = 'Enter a valid email address'
  if (password.length < 8) errors.password = 'At least 8 characters'
  else if (password.length > 72) errors.password = 'At most 72 characters'
  else if (!/[A-Za-z]/.test(password) || !/\d/.test(password)) {
    errors.password = 'Include at least one letter and one number'
  }
  return errors
}
