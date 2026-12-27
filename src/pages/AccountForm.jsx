import { useState } from 'react'
import { ArrowLeft } from 'lucide-react'
import { Link, useNavigate } from 'react-router-dom'
import RegistrationSteps from '../components/RegistrationSteps'
import WalletOption from '../components/WalletOption'
import { SignInLink } from '../components/SignInSheet'

export default function AccountForm({ mode }) {
  const login = mode === 'signin'
  const navigate = useNavigate()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  async function submit(event) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    setBusy(true); setError('')
    try {
      const response = await fetch('/api/account', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: login ? 'login' : 'register', role: 'buyer', name: data.get('name'), email: data.get('email'), password: data.get('password') }) })
      const result = await response.json().catch(() => ({}))
      if (!response.ok) throw new Error(result.error || 'Please try again.')
      window.dispatchEvent(new Event('vora:account-changed'))
      navigate('/register', { replace: true })
    } catch (err) { setError(err.message || 'Could not connect. Please try again.') } finally { setBusy(false) }
  }
  return <main className="account-page section-shell"><Link className="market-back" to="/register"><ArrowLeft size={16}/> Back</Link><section className="account-card account-selection" aria-labelledby="account-form-title"><span className="market-eyebrow">{login ? 'WELCOME BACK' : 'BUYER ACCOUNT'}</span><h1 id="account-form-title">{login ? 'Sign in to Vora' : 'Create your buyer account'}<span>.</span></h1><p>{login ? 'Pick up where you left off.' : 'Find something you love from independent businesses.'}</p>{!login && <><WalletOption/><div className="wallet-email-divider">or use your email</div></>}<form className="account-fields" onSubmit={submit}>{!login && <RegistrationSteps role="buyer" current="account"/>}{!login && <label>Full name<input name="name" required maxLength="150" autoComplete="name" placeholder="Your name"/></label>}<label>Email address<input name="email" required type="email" maxLength="254" autoComplete="email" placeholder="you@example.com"/></label><label>Password<input name="password" required type="password" minLength={login ? undefined : 8} autoComplete={login ? 'current-password' : 'new-password'} placeholder={login ? 'Your password' : 'At least 8 characters'}/></label>{login && <Link className="signin-sheet-forgot" to="/forgot-password">Forgot password?</Link>}{error && <p role="alert" className="account-error">{error}</p>}<button className="button button-dark" disabled={busy}>{busy ? 'Please wait…' : login ? 'Sign in' : 'Create buyer account'}</button></form><p className="account-switch">{login ? <>New to Vora Market? <Link to="/register">Create an account</Link></> : <>Already have an account? <SignInLink/></>}</p></section></main>
}
