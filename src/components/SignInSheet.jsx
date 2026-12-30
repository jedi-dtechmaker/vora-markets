import { createContext, useContext, useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { X } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import './SignInSheet.css'

const SignInContext = createContext(null)
const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])'

function focusSheet(sheet) {
  if (!sheet) return
  const touchDevice = window.matchMedia?.('(pointer: coarse)')?.matches
  const target = touchDevice ? sheet : (sheet.querySelector('input') || sheet)
  target.focus({ preventScroll: true })
}

export function SignInLink({ className = '' }) {
  const open = useContext(SignInContext)
  return <button type="button" className={`signin-sheet-link ${className}`} onClick={open}>Sign in</button>
}

export function SignInProvider({ children }) {
  const [open, setOpen] = useState(false)
  const navigate = useNavigate()
  return <SignInContext.Provider value={() => setOpen(true)}>
    {children}
    {open && <SignInSheet onClose={() => setOpen(false)} onSuccess={user => {
      setOpen(false)
      window.dispatchEvent(new Event('vora:account-changed'))
      navigate(user?.role === 'seller' ? '/seller' : '/register', { replace: true })
    }} />}
  </SignInContext.Provider>
}

function SignInSheet({ onClose, onSuccess }) {
  const dialog = useRef(null)
  const request = useRef(null)
  const [busy, setBusy] = useState(false)
  const [mode, setMode] = useState('signin')
  const [email, setEmail] = useState('')
  const [error, setError] = useState('')
  const closeRef = useRef(onClose)
  closeRef.current = onClose
  useEffect(() => {
    const previousFocus = document.activeElement
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    focusSheet(dialog.current)
    const onKeyDown = event => {
      if (event.key === 'Escape') { event.preventDefault(); closeRef.current(); return }
      if (event.key !== 'Tab' || !dialog.current) return
      const items = [...dialog.current.querySelectorAll(focusableSelector)].filter(item => item.getClientRects().length)
      if (!items.length) { event.preventDefault(); dialog.current.focus(); return }
      const first = items[0], last = items[items.length - 1]
      if (event.shiftKey && (document.activeElement === first || !dialog.current.contains(document.activeElement))) { event.preventDefault(); last.focus() }
      else if (!event.shiftKey && (document.activeElement === last || !dialog.current.contains(document.activeElement))) { event.preventDefault(); first.focus() }
    }
    document.addEventListener('keydown', onKeyDown)
    return () => { request.current?.abort(); document.removeEventListener('keydown', onKeyDown); document.body.style.overflow = previousOverflow; if (previousFocus?.isConnected) previousFocus.focus() }
  }, [])
  useEffect(() => { focusSheet(dialog.current) }, [mode])
  async function submit(event) {
    event.preventDefault()
    if (busy) return
    const form = new FormData(event.currentTarget)
    setBusy(true); setError('')
    request.current = new AbortController()
    try {
      const response = await fetch('/api/account', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(mode === 'forgot' ? { action: 'forgotPassword', email: form.get('email') } : { action: 'login', email: form.get('email'), password: form.get('password') }), signal: request.current.signal })
      const result = await response.json().catch(() => ({}))
      if (!response.ok) throw new Error(result.error || 'Could not sign in. Please try again.')
      if (mode === 'forgot') setMode('sent')
      else onSuccess(result.user)
    } catch (err) { if (err.name !== 'AbortError') setError(err.message || 'Could not connect. Please try again.') } finally { setBusy(false) }
  }
  return createPortal(<div className="signin-sheet-backdrop" onMouseDown={event => { if (event.target === event.currentTarget) onClose() }}>
    <section className="signin-sheet" role="dialog" aria-modal="true" aria-labelledby="signin-sheet-title" ref={dialog} tabIndex="-1">
      <div className="signin-sheet-grab" aria-hidden="true"/>
      <button type="button" className="signin-sheet-close" aria-label="Close sign in" onClick={onClose}><X size={20}/></button>
      <span className="signin-sheet-eyebrow">{mode === 'signin' ? 'WELCOME BACK' : 'ACCOUNT RECOVERY'}</span>
      <h2 id="signin-sheet-title">{mode === 'signin' ? 'Sign in to Vora' : mode === 'forgot' ? 'Reset your password' : 'Check your email'}<span>.</span></h2>
      <p>{mode === 'signin' ? 'Pick up where you left off.' : mode === 'forgot' ? 'Enter your email and we’ll send you a reset link.' : 'If an account exists for that email, a reset link has been sent.'}</p>
      {mode !== 'sent' && <form className="signin-sheet-form" onSubmit={submit}>
        <label>Email address<input name="email" type="email" autoComplete="email" placeholder="you@example.com" value={email} onChange={event => setEmail(event.target.value)} required/></label>
        {mode === 'signin' && <><label>Password<input name="password" type="password" autoComplete="current-password" placeholder="Your password" required/></label><button type="button" className="signin-sheet-forgot" disabled={busy} onClick={() => { setError(''); setMode('forgot') }}>Forgot password?</button></>}
        {error && <p className="signin-sheet-error" role="alert">{error}</p>}
        <button className="signin-sheet-submit" type="submit" disabled={busy}>{busy ? 'Please wait…' : mode === 'forgot' ? 'Send reset link' : 'Sign in'}</button>
      </form>}
      {mode !== 'signin' && <button type="button" className="signin-sheet-forgot signin-sheet-back" disabled={busy} onClick={() => { setError(''); setMode('signin') }}>Back to sign in</button>}
    </section>
  </div>, document.body)
}
