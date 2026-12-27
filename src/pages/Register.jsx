import { useEffect, useState } from 'react'
import { ArrowLeft, ArrowRight, Check, ShoppingBag, Store } from 'lucide-react'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import BrandLoader from '../components/BrandLoader'
import WalletOption from '../components/WalletOption'
import BuyerDashboard from '../components/BuyerDashboard'
import { SignInLink } from '../components/SignInSheet'

export default function Register({ onFooterVisibilityChange }) {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const location = useLocation()
  const [role, setRole] = useState(() => ['buyer', 'seller'].includes(params.get('role')) ? params.get('role') : '')
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    fetch('/api/account', { signal: controller.signal }).then(r => { if (!r.ok) throw new Error(); return r.json() }).then(data => setUser(data.user)).catch(err => { if (err.name !== 'AbortError') setError('Could not load your account. Please try again.') }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [location.key])
  useEffect(() => {
    onFooterVisibilityChange?.(!loading && !user, !loading && !!user)
    return () => onFooterVisibilityChange?.(false, false)
  }, [loading, user, onFooterVisibilityChange])
  useEffect(() => {
    if (loading || !user || location.hash !== '#sign-out') return
    const frame = requestAnimationFrame(() => document.getElementById('sign-out')?.scrollIntoView({ block: 'center' }))
    return () => cancelAnimationFrame(frame)
  }, [loading, user, location.hash])
  async function logout() {
    setBusy(true); setError('')
    try { const response = await fetch('/api/account', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'logout' }) }); if (!response.ok) throw new Error('Could not sign out. Please try again.'); setUser(null); window.dispatchEvent(new Event('vora:account-changed')) } catch (err) { setError(err.message) } finally { setBusy(false) }
  }
  if (!loading && user?.role === 'buyer') return <BuyerDashboard user={user} onSignOut={logout} busy={busy} error={error}/>
  return <main className="account-page section-shell">
    <Link className="market-back" to="/"><ArrowLeft size={16}/> Back to home</Link>
    <section className="account-card account-selection" aria-labelledby="account-title">
      {loading ? <BrandLoader compact/> : error && !user ? <><p role="alert" className="account-error">{error}</p><button className="button button-dark" onClick={() => window.location.reload()}>Try again</button></> : user ? <><span className="market-eyebrow">YOUR ACCOUNT</span><h1 id="account-title">Welcome, {user.name}<span>.</span></h1><p>Signed in as {user.email} · {user.role}</p>{user.role === 'seller' && <p><Link className="market-text-link" to="/seller/onboarding">Continue store setup <ArrowRight size={15} aria-hidden="true"/></Link><br/><Link className="market-text-link" to="/seller">Open your seller workspace <ArrowRight size={15} aria-hidden="true"/></Link></p>}<WalletOption dashboard/><button id="sign-out" className="button button-dark" disabled={busy} onClick={logout}>Sign out</button><p><Link className="market-text-link account-explore" to="/marketplace">Explore the marketplace <ArrowRight size={15} aria-hidden="true"/></Link></p>{error && <p role="alert" className="account-error">{error}</p>}</> : <><span className="market-eyebrow">WELCOME TO VORAMARKET</span><h1 id="account-title">How will you use Vora<span>?</span></h1><p>Choose how you’d like to get started.</p><div className="account-choices" role="group" aria-label="Choose an account type"><button type="button" className={role === 'buyer' ? 'selected' : ''} aria-pressed={role === 'buyer'} onClick={() => setRole('buyer')}><ShoppingBag size={23}/><strong>Buyer</strong><span>Discover and shop</span>{role === 'buyer' && <Check className="account-choice-check" size={18}/>}</button><button type="button" className={role === 'seller' ? 'selected' : ''} aria-pressed={role === 'seller'} onClick={() => setRole('seller')}><Store size={23}/><strong>Seller</strong><span>Grow your business</span>{role === 'seller' && <Check className="account-choice-check" size={18}/>}</button></div><button className="button button-dark account-continue" disabled={!role} onClick={() => navigate(role === 'seller' ? '/seller/onboarding' : '/register/buyer')}>Continue</button><p className="account-switch">Already have an account? <SignInLink/></p></>}
    </section>
  </main>
}
