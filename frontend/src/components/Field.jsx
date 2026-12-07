import { useId } from 'react'

/** Label + control + inline error, wired up for screen readers. */
export default function Field({ label, error, hint, children }) {
  const id = useId()
  const errorId = `${id}-error`
  const control = children({
    id,
    'aria-invalid': error ? true : undefined,
    'aria-describedby': error ? errorId : undefined,
  })
  return (
    <div className={error ? 'field field--invalid' : 'field'}>
      <label htmlFor={id}>{label}</label>
      {control}
      {hint && !error && <small className="field__hint">{hint}</small>}
      {error && (
        <small id={errorId} className="field__error">
          {error}
        </small>
      )}
    </div>
  )
}
