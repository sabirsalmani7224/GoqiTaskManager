// Initial-letter avatar. The colour is picked from the name so the same
// person always gets the same colour.
const TONES = ['green', 'sand', 'teal', 'sky', 'rose']

function tone(name = '') {
  let h = 0
  for (const ch of name) h = (h * 31 + ch.charCodeAt(0)) >>> 0
  return TONES[h % TONES.length]
}

export default function Avatar({ name, size = 'md', title }) {
  // Up to two initials ("Alice Sharma" → "AS") so people sharing a first letter stay distinguishable.
  const initial =
    (name ?? '')
      .trim()
      .split(/\s+/)
      .slice(0, 2)
      .map((w) => w.charAt(0).toUpperCase())
      .join('') || '?'
  return (
    <span className={`avatar avatar--${size} avatar--${tone(name)}`} title={title ?? name} aria-hidden={!title}>
      {initial}
    </span>
  )
}
