import { useEffect, useRef, useState } from 'react'
import Field from './Field.jsx'
import Icon from './Icon.jsx'
import ErrorBanner from './ErrorBanner.jsx'
import { PRIORITIES, STATUSES, validateTask } from '../lib/validateTask.js'

const EMPTY = { title: '', description: '', status: 'todo', priority: 'medium', due_date: '', user_id: '' }

/**
 * Create / edit dialog. Validates on the client first, then shows any
 * field errors the server returns (422) next to the matching inputs.
 * `users` is only passed for admins, who can choose the owner.
 */
export default function TaskForm({ task, users, currentUserId, onSubmit, onCancel }) {
  const [values, setValues] = useState(() =>
    task
      ? {
          title: task.title,
          description: task.description ?? '',
          status: task.status,
          priority: task.priority,
          due_date: task.due_date ?? '',
          user_id: String(task.owner.id),
        }
      : { ...EMPTY, user_id: String(currentUserId) },
  )
  const [errors, setErrors] = useState({})
  const [formError, setFormError] = useState(null)
  const [submitting, setSubmitting] = useState(false)
  const dialogRef = useRef(null)

  useEffect(() => {
    const dialog = dialogRef.current
    dialog?.showModal()
    // showModal() focuses the first focusable element (the close button);
    // put the cursor in the title instead so you can start typing.
    dialog?.querySelector('input')?.focus()
    return () => dialog?.close()
  }, [])

  function update(field) {
    return (e) => {
      setValues((v) => ({ ...v, [field]: e.target.value }))
      setErrors((errs) => ({ ...errs, [field]: undefined }))
    }
  }

  async function handleSubmit(e) {
    e.preventDefault()
    const clientErrors = validateTask(values)
    setErrors(clientErrors)
    if (Object.keys(clientErrors).length > 0) return

    const payload = {
      title: values.title.trim(),
      description: values.description.trim() || null,
      status: values.status,
      priority: values.priority,
      due_date: values.due_date || null,
    }
    if (users) payload.user_id = Number(values.user_id)

    setSubmitting(true)
    setFormError(null)
    try {
      await onSubmit(payload)
    } catch (err) {
      if (err.status === 422 && err.details) setErrors(err.details)
      setFormError(err.status === 422 ? 'Please fix the highlighted fields.' : err.message)
      setSubmitting(false)
    }
  }

  return (
    <dialog
      ref={dialogRef}
      className="dialog"
      onCancel={(e) => {
        e.preventDefault()
        if (!submitting) onCancel()
      }}
      aria-labelledby="task-form-title"
    >
      <form onSubmit={handleSubmit} noValidate>
        <div className="dialog__header">
          <h2 id="task-form-title">{task ? 'Edit task' : 'New task'}</h2>
          <button type="button" className="icon-btn" onClick={onCancel} disabled={submitting} aria-label="Close">
            <Icon name="x" />
          </button>
        </div>
        <ErrorBanner error={formError} />

        <Field label="Title" error={errors.title}>
          {(p) => <input {...p} value={values.title} onChange={update('title')} maxLength={200} autoFocus />}
        </Field>

        <Field label="Description" error={errors.description} hint="Optional">
          {(p) => <textarea {...p} rows={4} value={values.description} onChange={update('description')} />}
        </Field>

        <div className="grid-3">
          <Field label="Status" error={errors.status}>
            {(p) => (
              <select {...p} value={values.status} onChange={update('status')}>
                {STATUSES.map((s) => (
                  <option key={s.value} value={s.value}>
                    {s.label}
                  </option>
                ))}
              </select>
            )}
          </Field>
          <Field label="Priority" error={errors.priority}>
            {(p) => (
              <select {...p} value={values.priority} onChange={update('priority')}>
                {PRIORITIES.map((pr) => (
                  <option key={pr.value} value={pr.value}>
                    {pr.label}
                  </option>
                ))}
              </select>
            )}
          </Field>
          <Field label="Due date" error={errors.due_date}>
            {(p) => <input {...p} type="date" value={values.due_date} onChange={update('due_date')} />}
          </Field>
        </div>

        {users && (
          <Field label="Owner" error={errors.user_id}>
            {(p) => (
              <select {...p} value={values.user_id} onChange={update('user_id')}>
                {users.map((u) => (
                  <option key={u.id} value={u.id}>
                    {u.name} ({u.email})
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}

        <div className="dialog__actions">
          <button type="button" className="btn btn--ghost" onClick={onCancel} disabled={submitting}>
            Cancel
          </button>
          <button type="submit" className="btn btn--primary" disabled={submitting}>
            {submitting ? 'Saving…' : task ? 'Save changes' : 'Create task'}
          </button>
        </div>
      </form>
    </dialog>
  )
}
