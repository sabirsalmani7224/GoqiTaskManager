import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { aiApi, taskApi } from '../api/client.js'
import { useAuth } from '../auth/AuthContext.jsx'
import Avatar from '../components/Avatar.jsx'
import Icon from '../components/Icon.jsx'
import Spinner from '../components/Spinner.jsx'
import { dueLabel, localDateString } from '../lib/dates.js'
import { useAdminUsers } from '../lib/useAdminUsers.js'
import { PRIORITIES, priorityLabel } from '../lib/validateTask.js'

const EXAMPLES = {
  admin: [
    'We launch the new landing page next Friday. Bob does the design, Alice writes the copy.',
    'Prepare the Q1 report by end of month and share it with the team',
    'Customers can’t reset their password — fix it urgently',
  ],
  user: [
    'Plan my week: finish the API docs by Wednesday and review two pull requests',
    'Book flights and hotel for the Pune conference on the 20th',
    'Clean up the backlog, nothing urgent',
  ],
}

let nextId = 1

/**
 * AI Chat: describe a requirement in plain language, get proposed tasks back
 * (split up, prioritised, dated and assigned), review them, then create the
 * ones you keep. Creation goes through the normal tasks API, so the server
 * still enforces validation and who may assign to whom.
 */
export default function AiChatPage() {
  const { user, isAdmin } = useAuth()
  const users = useAdminUsers(isAdmin)
  const [messages, setMessages] = useState([])
  const [draft, setDraft] = useState('')
  const [thinking, setThinking] = useState(false)
  const endRef = useRef(null)
  const inputRef = useRef(null)

  useEffect(() => {
    endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' })
  }, [messages, thinking])

  function updateMessage(id, patch) {
    setMessages((list) => list.map((m) => (m.id === id ? { ...m, ...(typeof patch === 'function' ? patch(m) : patch) } : m)))
  }

  async function send(text) {
    const message = text.trim()
    if (!message || thinking) return
    // Earlier turns give the model context for follow-ups like "make the first one high priority".
    const history = messages
      .filter((m) => !m.error)
      .flatMap((m) => (m.role === 'user' ? [{ role: 'user', text: m.text }] : [{ role: 'model', text: describe(m) }]))
      .slice(-10)

    setMessages((list) => [...list, { id: nextId++, role: 'user', text: message }])
    setDraft('')
    setThinking(true)
    try {
      const res = await aiApi.plan(message, history, localDateString())
      setMessages((list) => [
        ...list,
        {
          id: nextId++,
          role: 'assistant',
          text: res.reply,
          tasks: res.tasks.map((t, i) => ({ ...t, key: i, selected: true, assigneeId: t.assignee.id })),
          created: null,
          creating: false,
          createError: null,
        },
      ])
    } catch (err) {
      setMessages((list) => [...list, { id: nextId++, role: 'assistant', error: true, text: err.message }])
    } finally {
      setThinking(false)
      inputRef.current?.focus()
    }
  }

  async function createTasks(msg) {
    const picked = msg.tasks.filter((t) => t.selected)
    if (picked.length === 0) return
    updateMessage(msg.id, { creating: true, createError: null })
    const results = await Promise.allSettled(
      picked.map((t) =>
        taskApi.create({
          title: t.title,
          description: t.description,
          priority: t.priority,
          due_date: t.due_date,
          status: 'todo',
          ...(isAdmin ? { user_id: t.assigneeId } : {}),
        }),
      ),
    )
    const ok = results.filter((r) => r.status === 'fulfilled').length
    const failed = results.find((r) => r.status === 'rejected')
    updateMessage(msg.id, {
      creating: false,
      created: ok > 0 ? ok : null,
      createError: failed ? `${results.length - ok} task(s) could not be created: ${failed.reason.message}` : null,
    })
  }

  function onKeyDown(e) {
    if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
      e.preventDefault()
      send(draft)
    }
  }

  const firstName = user?.name?.split(' ')[0] ?? ''

  return (
    <div className="ai-page">
      <div className="page-head">
        <div>
          <h1>AI Chat</h1>
          <p className="page-head__sub">
            {isAdmin
              ? 'Describe what needs to happen. I’ll split it into tasks, set priorities and dates, and suggest who should do each one.'
              : 'Describe what you need to get done. I’ll split it into tasks with priorities and due dates.'}
          </p>
        </div>
      </div>

      <div className="ai-chat card">
        <div className="ai-chat__log" aria-live="polite">
          {messages.length === 0 && (
            <div className="ai-empty">
              <span className="ai-empty__icon">
                <Icon name="sparkle" size={28} />
              </span>
              <h3>Hi {firstName}, what are we working on?</h3>
              <p>You review every suggestion before anything is created.</p>
              <div className="ai-examples">
                {EXAMPLES[isAdmin ? 'admin' : 'user'].map((ex) => (
                  <button key={ex} type="button" className="ai-example" onClick={() => send(ex)}>
                    {ex}
                  </button>
                ))}
              </div>
            </div>
          )}

          {messages.map((m) =>
            m.role === 'user' ? (
              <div key={m.id} className="bubble bubble--user">
                {m.text}
              </div>
            ) : (
              <div key={m.id} className="ai-turn">
                <span className="ai-turn__avatar" aria-hidden="true">
                  <Icon name="sparkle" size={18} />
                </span>
                <div className="ai-turn__body">
                  <div className={m.error ? 'bubble bubble--ai bubble--error' : 'bubble bubble--ai'}>{m.text}</div>
                  {m.tasks?.length > 0 && (
                    <Proposal
                      msg={m}
                      users={isAdmin ? users : null}
                      onToggle={(key) =>
                        updateMessage(m.id, (cur) => ({
                          tasks: cur.tasks.map((t) => (t.key === key ? { ...t, selected: !t.selected } : t)),
                        }))
                      }
                      onChange={(key, patch) =>
                        updateMessage(m.id, (cur) => ({
                          tasks: cur.tasks.map((t) => (t.key === key ? { ...t, ...patch } : t)),
                        }))
                      }
                      onCreate={() => createTasks(m)}
                    />
                  )}
                </div>
              </div>
            ),
          )}

          {thinking && (
            <div className="ai-turn">
              <span className="ai-turn__avatar" aria-hidden="true">
                <Icon name="sparkle" size={18} />
              </span>
              <div className="bubble bubble--ai bubble--thinking">
                <Spinner inline label="Planning your tasks…" />
              </div>
            </div>
          )}
          <div ref={endRef} />
        </div>

        <form
          className="ai-composer"
          onSubmit={(e) => {
            e.preventDefault()
            send(draft)
          }}
        >
          <textarea
            ref={inputRef}
            rows={1}
            value={draft}
            maxLength={2000}
            onChange={(e) => setDraft(e.target.value)}
            onKeyDown={onKeyDown}
            placeholder={isAdmin ? 'e.g. “Ship the mobile release by the 20th, Bob on QA”' : 'e.g. “Finish the report by Friday”'}
            aria-label="Describe your requirement"
            disabled={thinking}
            autoFocus
          />
          <button type="submit" className="btn btn--primary ai-composer__send" disabled={thinking || !draft.trim()} aria-label="Send">
            <Icon name="send" size={18} strokeWidth={2} />
          </button>
        </form>
      </div>
    </div>
  )
}

function Proposal({ msg, users, onToggle, onChange, onCreate }) {
  const today = localDateString()
  const selectedCount = msg.tasks.filter((t) => t.selected).length
  const done = msg.created !== null

  return (
    <div className="proposal">
      <ul className="proposal__list">
        {msg.tasks.map((t) => {
          const assignee = users?.find((u) => u.id === t.assigneeId) ?? t.assignee
          return (
            <li key={t.key} className={t.selected ? 'proposal__item' : 'proposal__item is-off'}>
              <input
                type="checkbox"
                checked={t.selected}
                onChange={() => onToggle(t.key)}
                disabled={done || msg.creating}
                aria-label={`Include “${t.title}”`}
              />
              <div className="proposal__main">
                <span className="proposal__title">{t.title}</span>
                {t.description && <span className="proposal__desc">{t.description}</span>}
                <div className="proposal__meta">
                  {done || msg.creating ? (
                    <span className={`pill pill--priority-${t.priority}`}>
                      <Icon name="flag" size={13} strokeWidth={2} />
                      {priorityLabel(t.priority)}
                    </span>
                  ) : (
                    <select
                      className={`pill-select pill--priority-${t.priority}`}
                      value={t.priority}
                      onChange={(e) => onChange(t.key, { priority: e.target.value })}
                      aria-label="Priority"
                    >
                      {PRIORITIES.map((p) => (
                        <option key={p.value} value={p.value}>
                          {p.label} priority
                        </option>
                      ))}
                    </select>
                  )}
                  {t.due_date && (
                    <span className="proposal__due">
                      <Icon name="calendar" size={15} />
                      {dueLabel(t.due_date, today)}
                    </span>
                  )}
                </div>
              </div>
              <div className="proposal__assignee">
                <Avatar name={assignee.name} size="sm" />
                {users && !done && !msg.creating ? (
                  <select
                    value={t.assigneeId}
                    onChange={(e) => onChange(t.key, { assigneeId: Number(e.target.value) })}
                    aria-label={`Assignee for “${t.title}”`}
                  >
                    {users.map((u) => (
                      <option key={u.id} value={u.id}>
                        {u.name}
                      </option>
                    ))}
                  </select>
                ) : (
                  <span>{assignee.name}</span>
                )}
              </div>
            </li>
          )
        })}
      </ul>

      <div className="proposal__actions">
        {done ? (
          <span className="proposal__done">
            <Icon name="checkCircle" size={18} />
            Created {msg.created} task{msg.created === 1 ? '' : 's'} ·{' '}
            <Link to="/tasks" className="link">
              View tasks
            </Link>
          </span>
        ) : (
          <button type="button" className="btn btn--primary btn--small" onClick={onCreate} disabled={msg.creating || selectedCount === 0}>
            {msg.creating ? 'Creating…' : `Create ${selectedCount} task${selectedCount === 1 ? '' : 's'}`}
          </button>
        )}
      </div>
      {msg.createError && <p className="proposal__error">{msg.createError}</p>}
    </div>
  )
}

// What the assistant proposed, as plain text for the conversation history.
function describe(m) {
  if (!m.tasks?.length) return m.text
  const lines = m.tasks.map(
    (t) => `- ${t.title} (priority ${t.priority}${t.due_date ? `, due ${t.due_date}` : ''}, assignee id ${t.assigneeId})`,
  )
  const state = m.created ? 'ALREADY CREATED (do not propose these again)' : 'proposed, not created yet'
  return `${m.text}\nTasks (${state}):\n${lines.join('\n')}`
}
