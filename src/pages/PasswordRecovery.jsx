import { useEffect, useState } from 'react'
import { ArrowLeft, MailCheck } from 'lucide-react'
import { Link } from 'react-router-dom'
import { SignInLink } from '../components/SignInSheet'

async function accountRequest(payload) {
  const response = await fetch('/api/account', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
  const result = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(result.error || 'Something went wrong. Please try again.')
  return result
}
export function ForgotPassword() {
  const [busy, setBusy] = useState(false), [sent, setSent] = useState(false), [error, setError] = useState('')
  async function submit(event) {
    event.preventDefault(); setError(''); setBusy(true)
    try { await accountRequest({ action: 'forgotPassword', email: new FormData(event.currentTarget).get('email') }); setSent(true) }
    catch (err) { setError(err.message || 'Could not connect. Please try again.') } finally { setBusy(false) }
  }
  return <main className="account-page section-shell"><Link className="market-back" to="/signin"><ArrowLeft size={16}/> Back to sign in</Link><section className="account-card account-selection"><span className="market-eyebrow">ACCOUNT RECOVERY</span><h1>{sent ? 'Check your email' : 'Reset your password'}<span>.</span></h1>{sent ? <><MailCheck size={30} color="#087957" aria-hidden="true"/><p>If an account exists for that email, a reset link has been sent.</p><p className="account-switch">Remembered it? <SignInLink/></p></> : <><p>Enter your email and we’ll send you a reset link.</p><form className="account-fields" onSubmit={submit}><label>Email address<input name="email" type="email" autoComplete="email" placeholder="you@example.com" required/></label>{error && <p className="account-error" role="alert">{error}</p>}<button className="button button-dark" disabled={busy}>{busy ? 'Please wait…' : 'Send reset link'}</button></form><p className="account-switch">Remembered it? <SignInLink/></p></>}</section></main>
}
export function ResetPassword() {
  const [token] = useState(() => new URLSearchParams(window.location.hash.slice(1)).get('token') || '')
  const [busy, setBusy] = useState(false), [done, setDone] = useState(false), [error, setError] = useState('')
  useEffect(() => { if (window.location.hash) window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search) }, [])
  async function submit(event) {
    event.preventDefault(); setError('')
    const form = new FormData(event.currentTarget), password = form.get('password'), confirmation = form.get('confirmation')
    if (password !== confirmation) { setError('Passwords do not match.'); return }
    const bytes = new TextEncoder().encode(password).length
    if (bytes < 8 || bytes > 72) { setError('Use a password between 8 and 72 bytes.'); return }
    setBusy(true)
    try { await accountRequest({ action: 'resetPassword', token, password }); setDone(true); window.dispatchEvent(new Event('vora:account-changed')) }
    catch (err) { setError(err.message || 'Could not connect. Please try again.') } finally { setBusy(false) }
  }
  const valid = /^[a-f0-9]{64}$/.test(token)
  return <main className="account-page section-shell"><section className="account-card account-selection"><span className="market-eyebrow">ACCOUNT RECOVERY</span><h1>{done ? 'Password updated' : 'Choose a new password'}<span>.</span></h1>{done ? <><p>Your password has been updated. Sign in to continue.</p><p className="account-switch"><SignInLink/></p></> : valid ? <><p>Enter a new password for your VoraMarket account.</p><form className="account-fields" onSubmit={submit}><label>New password<input name="password" type="password" autoComplete="new-password" minLength={8} maxLength={72} required/></label><label>Confirm password<input name="confirmation" type="password" autoComplete="new-password" minLength={8} maxLength={72} required/></label>{error && <p className="account-error" role="alert">{error}</p>}<button className="button button-dark" disabled={busy}>{busy ? 'Updating…' : 'Update password'}</button></form><p className="account-switch">Link expired? <Link to="/forgot-password">Request a new one</Link></p></> : <><p>This reset link is invalid or has expired.</p><Link className="button button-dark" to="/forgot-password">Request a new link</Link></>}</section></main>
}
