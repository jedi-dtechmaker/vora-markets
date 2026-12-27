import { useEffect, useState } from 'react'
import StoreThemeControls, { defaultStoreTheme } from './StoreThemeControls'

export default function StoreAppearanceEditor({ appearance }) {
  const [theme, setTheme] = useState(() => ({ ...defaultStoreTheme, look: 'elegant', ...appearance }))
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  useEffect(() => { setTheme({ ...defaultStoreTheme, look: 'elegant', ...appearance }) }, [appearance])
  async function save(event) {
    event.preventDefault(); setBusy(true); setMessage(''); setError('')
    try {
      const response = await fetch('/api/seller', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'update_appearance', appearance: theme }) })
      const result = await response.json().catch(() => ({}))
      if (!response.ok) throw new Error(result.error || 'Could not save your store style.')
      setMessage('Store style saved.')
    } catch (err) { setError(err.message || 'Could not save your store style.') } finally { setBusy(false) }
  }
  return <section className="seller-appearance"><h2>Store appearance</h2><p>Choose a design, font and colors for your storefront.</p><form className="account-fields" onSubmit={save}><label>Store design<select value={theme.look} onChange={event => { setTheme(old => ({ ...old, look: event.target.value })); setMessage(''); setError('') }}><option value="elegant">Elegant</option><option value="lisa">Lisa</option><option value="modern">Modern</option></select></label><StoreThemeControls value={theme} onChange={(key, value) => { setTheme(old => ({ ...old, [key]: value })); setMessage(''); setError('') }}/>{error && <p className="account-error" role="alert">{error}</p>}{message && <p role="status">{message}</p>}<button type="submit" className="button button-dark" disabled={busy}>{busy ? 'Saving…' : 'Save store style'}</button></form></section>
}
