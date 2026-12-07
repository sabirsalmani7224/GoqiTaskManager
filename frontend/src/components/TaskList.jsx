import { STATUSES, priorityLabel, statusLabel } from '../lib/validateTask.js'
import { dueLabel, formatDate, isOverdue, localDateString } from '../lib/dates.js'
import Avatar from './Avatar.jsx'
import Icon from './Icon.jsx'
import Menu from './Menu.jsx'

/** Round status button: empty (to do), dotted (in progress), ticked (done). Click toggles done. */
function StatusToggle({ task, disabled, onToggle }) {
  const done = task.status === 'done'
  return (
    <button
      type="button"
      className={`check check--${task.status}`}
      onClick={onToggle}
      disabled={disabled}
      aria-label={done ? `Reopen "${task.title}"` : `Mark "${task.title}" as done`}
      title={done ? 'Reopen' : 'Mark as done'}
    >
      <Icon name={done ? 'checkCircle' : task.status === 'in-progress' ? 'circleDot' : 'circle'} size={22} />
    </button>
  )
}

export default function TaskList({ tasks, showOwner, busyIds, onStatusChange, onEdit, onDelete, compact = false }) {
  const today = localDateString()

  return (
    <ul className={compact ? 'rows rows--compact' : 'rows'}>
      {tasks.map((task) => {
        const busy = busyIds.has(task.id)
        const overdue = isOverdue(task, today)
        // Finished tasks just show the date; "late" only matters while open.
        const due = task.status === 'done' ? formatDate(task.due_date) : dueLabel(task.due_date, today)
        const statusItems = STATUSES.filter((s) => s.value !== task.status).map((s) => ({
          label: `Mark as ${s.label.toLowerCase()}`,
          icon: <Icon name={s.value === 'done' ? 'checkCircle' : s.value === 'in-progress' ? 'circleDot' : 'inbox'} size={18} />,
          onSelect: () => onStatusChange(task, s.value),
        }))

        return (
          <li key={task.id} className={`row row--${task.status}${busy ? ' is-busy' : ''}`} aria-busy={busy}>
            <StatusToggle
              task={task}
              disabled={busy}
              onToggle={() => onStatusChange(task, task.status === 'done' ? 'todo' : 'done')}
            />

            <button type="button" className="row__body" onClick={() => onEdit(task)} disabled={busy}>
              <span className="row__title">{task.title}</span>
              {!compact && task.description && <span className="row__desc">{task.description}</span>}
            </button>

            <div className="row__meta">
              {task.status === 'in-progress' && <span className="pill pill--amber">{statusLabel(task.status)}</span>}
              {task.priority !== 'low' && (
                <span className={`pill pill--priority-${task.priority}`}>
                  <Icon name="flag" size={13} strokeWidth={2} />
                  {priorityLabel(task.priority)}
                </span>
              )}
              {due && (
                <span className={overdue ? 'row__due is-late' : 'row__due'}>
                  {overdue && <Icon name="alert" size={15} />}
                  {due}
                </span>
              )}
            </div>

            {!compact && (
              <Menu
                label={`Actions for ${task.title}`}
                trigger={<Icon name="more" />}
                items={[
                  { label: 'Edit', icon: <Icon name="pencil" size={18} />, onSelect: () => onEdit(task) },
                  ...statusItems,
                  'divider',
                  { label: 'Delete', icon: <Icon name="trash" size={18} />, danger: true, onSelect: () => onDelete(task) },
                ]}
              />
            )}

            {showOwner && <Avatar name={task.owner.name} size="sm" title={`Owner: ${task.owner.name}`} />}
          </li>
        )
      })}
    </ul>
  )
}
