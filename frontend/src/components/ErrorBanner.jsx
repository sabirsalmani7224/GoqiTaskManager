export default function ErrorBanner({ error, onRetry, onDismiss }) {
  if (!error) return null
  const message = typeof error === 'string' ? error : error.message
  return (
    <div className="banner banner--error" role="alert">
      <span>{message}</span>
      <span className="banner__actions">
        {onRetry && (
          <button type="button" className="btn btn--small" onClick={onRetry}>
            Retry
          </button>
        )}
        {onDismiss && (
          <button type="button" className="btn btn--small btn--ghost" onClick={onDismiss} aria-label="Dismiss">
            ✕
          </button>
        )}
      </span>
    </div>
  )
}
