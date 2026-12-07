export default function Pagination({ meta, onPageChange, disabled }) {
  if (!meta || meta.total === 0) return null
  const { page, total_pages: totalPages, total, per_page: perPage } = meta
  const from = (page - 1) * perPage + 1
  const to = Math.min(page * perPage, total)

  return (
    <nav className="pagination" aria-label="Pagination">
      <span className="pagination__info">
        {from}–{to} of {total}
      </span>
      <div className="pagination__buttons">
        <button
          type="button"
          className="btn btn--small"
          onClick={() => onPageChange(page - 1)}
          disabled={disabled || page <= 1}
        >
          ← Prev
        </button>
        <span className="pagination__page">
          Page {page} of {totalPages}
        </span>
        <button
          type="button"
          className="btn btn--small"
          onClick={() => onPageChange(page + 1)}
          disabled={disabled || page >= totalPages}
        >
          Next →
        </button>
      </div>
    </nav>
  )
}
