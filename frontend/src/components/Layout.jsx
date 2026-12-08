import { useCallback, useEffect, useState } from 'react'
import { NavLink, Outlet, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { taskApi } from '../api/client.js'
import { useAuth } from '../auth/AuthContext.jsx'
import logo from '../assets/goqii-logo.jpg'
import { useAdminUsers } from '../lib/useAdminUsers.js'
import Avatar from './Avatar.jsx'
import Icon from './Icon.jsx'
import Menu from './Menu.jsx'
import TaskForm from './TaskForm.jsx'

/**
 * App shell: sidebar navigation, top bar (search, Quick task, account menu)
 * and the shared "new task" dialog.
 *
 * Pages get { openTaskForm, dataVersion } through the Outlet context:
 * dataVersion bumps whenever a task is created from the shell, so pages
 * re-fetch.
 */
export default function Layout() {
  const { user, isAdmin, logout } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [params] = useSearchParams()
  const users = useAdminUsers(isAdmin)

  const [navOpen, setNavOpen] = useState(false)
  const [taskFormOpen, setTaskFormOpen] = useState(false)
  const [dataVersion, setDataVersion] = useState(0)
  // The search box mirrors ?q= on the Tasks page and is empty elsewhere.
  const currentQuery = location.pathname === '/tasks' ? (params.get('q') ?? '') : ''

  // Keyboard shortcut: "n" opens a new task (ignored while typing).
  useEffect(() => {
    const onKey = (e) => {
      const tag = e.target.tagName
      if (e.key !== 'n' || e.metaKey || e.ctrlKey || e.altKey || ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) return
      if (document.querySelector('dialog[open]')) return
      e.preventDefault()
      setTaskFormOpen(true)
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  const openTaskForm = useCallback(() => setTaskFormOpen(true), [])

  async function handleCreate(payload) {
    await taskApi.create(payload)
    setTaskFormOpen(false)
    setDataVersion((v) => v + 1)
  }

  function handleSearch(e) {
    e.preventDefault()
    const term = String(new FormData(e.currentTarget).get('q') ?? '').trim()
    const next = new URLSearchParams()
    if (term) next.set('q', term)
    navigate(`/tasks${next.size ? `?${next}` : ''}`)
  }

  async function handleLogout() {
    await logout()
    navigate('/login', { replace: true })
  }

  const navItems = [
    { to: '/', label: 'Home', icon: 'home', end: true },
    { to: '/tasks', label: 'Tasks', icon: 'tasks' },
    { to: '/ai', label: 'AI Chat', icon: 'sparkle' },
    // Admin-only navigation is not rendered for regular users.
    ...(isAdmin ? [{ to: '/admin', label: 'Admin', icon: 'shield', badge: 'Admin' }] : []),
  ]

  return (
    <div className={navOpen ? 'shell is-nav-open' : 'shell'}>
      <aside className="sidebar" aria-label="Main navigation">
        <div className="brand">
          <img src={logo} alt="GOQii" className="brand__logo" />
          <span className="brand__divider" aria-hidden="true" />
          <span className="brand__product">Tasks</span>
        </div>

        <nav className="sidenav">
          {navItems.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.end}
              className="sidenav__link"
              onClick={() => setNavOpen(false)}
            >
              <Icon name={item.icon} size={22} />
              <span>{item.label}</span>
              {item.badge && <span className="pill pill--teal">{item.badge}</span>}
            </NavLink>
          ))}
        </nav>

        <div className="sidebar__footer">
          <Avatar name={user?.name} />
          <div className="sidebar__who">
            <strong>{user?.name}</strong>
            <span>{user?.email}</span>
          </div>
          <button type="button" className="icon-btn" onClick={handleLogout} aria-label="Log out" title="Log out">
            <Icon name="logout" />
          </button>
        </div>
      </aside>

      <button
        type="button"
        className="scrim"
        aria-label="Close navigation"
        tabIndex={navOpen ? 0 : -1}
        onClick={() => setNavOpen(false)}
      />

      <div className="main">
        <header className="topbar">
          <button
            type="button"
            className="icon-btn topbar__menu"
            aria-label="Open navigation"
            onClick={() => setNavOpen(true)}
          >
            <Icon name="menu" />
          </button>

          <form className="search" role="search" onSubmit={handleSearch} key={currentQuery}>
            <Icon name="search" size={20} />
            <label htmlFor="global-search" className="visually-hidden">
              Search tasks
            </label>
            <input
              id="global-search"
              name="q"
              type="search"
              placeholder="Search tasks"
              defaultValue={currentQuery}
              maxLength={100}
            />
          </form>

          <div className="topbar__actions">
            <button type="button" className="btn btn--primary" onClick={openTaskForm} title="Quick task (N)">
              <Icon name="plus" size={18} strokeWidth={2} />
              <span className="hide-sm">Quick task</span>
            </button>
            <Menu
              label="Account"
              trigger={<Avatar name={user?.name} />}
              items={[
                {
                  label: `${user?.name} · ${user?.role}`,
                  icon: <Icon name="users" size={18} />,
                  disabled: true,
                  onSelect: () => {},
                },
                'divider',
                { label: 'Log out', icon: <Icon name="logout" size={18} />, onSelect: handleLogout },
              ]}
            />
          </div>
        </header>

        <main className="content" id="content">
          <Outlet context={{ openTaskForm, dataVersion }} />
        </main>
      </div>

      {taskFormOpen && (
        <TaskForm
          users={isAdmin ? users : null}
          currentUserId={user.id}
          onSubmit={handleCreate}
          onCancel={() => setTaskFormOpen(false)}
        />
      )}
    </div>
  )
}
