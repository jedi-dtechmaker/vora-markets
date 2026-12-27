import { useEffect, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import SellerOnboarding from '../components/SellerOnboarding'
import BrandLoader from '../components/BrandLoader'

const pendingKey = 'vora-pending-seller'
function readPending() { try { return JSON.parse(sessionStorage.getItem(pendingKey) || '{}') } catch { return {} } }
async function request(path, payload) {
  const response = await fetch(path, payload ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) } : {})
  const result = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(result.error || 'Something went wrong. Please try again.')
  return result
}
export default function SellerOnboardingPage({ hasBottomNavigation = false }) {
  const navigate = useNavigate()
  const verificationPage = useLocation().pathname === '/seller/onboarding/verify'
  const [initial, setInitial] = useState(null)
  const [error, setError] = useState('')
  const [email, setEmail] = useState(() => readPending().email || '')
  useEffect(() => {
    let active = true
    async function load() {
      const { user } = await request('/api/account')
      if (!active) return
      if (user?.role === 'seller') {
        if (verificationPage) navigate('/seller/onboarding', { replace: true })
        const progress = await request('/api/onboarding')
        if (!active) return
        if (progress.completed_at) { navigate('/seller', { replace: true }); return }
        const step = progress.step === 'purpose' ? 'choice' : progress.step
        setInitial({ step, data: { businessName: user.businessName, email: user.email, ...progress.settings } })
      } else {
        const pending = readPending()
        if (verificationPage && !pending.email) navigate('/seller/onboarding', { replace: true })
        setInitial({ step: verificationPage && pending.email ? 'verify' : 'register', data: pending })
      }
    }
    load().catch(err => { if (active) setError(err.message) })
    return () => { active = false }
  }, [navigate])
  if (error) return <main className="account-page section-shell" role="alert">{error} <button onClick={() => window.location.reload()}>Try again</button></main>
  if (!initial) return <main><BrandLoader/></main>
  return <SellerOnboarding hasBottomNavigation={hasBottomNavigation} initialStep={initial.step} initialData={initial.data} verificationPage={verificationPage}
    onBackToAccount={() => navigate('/register')}
    onVerificationPageChange={(show, replace = false) => navigate(show ? '/seller/onboarding/verify' : '/seller/onboarding', { replace })}
    onRegister={async data => { const result = await request('/api/account', { action: 'register', role: 'seller', ...data }); const pending = { email: data.email.trim(), businessName: data.businessName, phone: data.phone, alreadyPending: !!result.alreadyPending, resendAvailableAt: Date.now() + (result.resendAfter || 0) * 1000 }; sessionStorage.setItem(pendingKey, JSON.stringify(pending)); setEmail(pending.email); return result }}
    onVerify={async code => { const result = await request('/api/account', { action: 'verifyEmail', email, code }); sessionStorage.removeItem(pendingKey); return result.user }}
    onResend={async () => { const result = await request('/api/account', { action: 'resendVerification', email }); const pending = { ...readPending(), resendAvailableAt: Date.now() + (result.resendAfter || 0) * 1000 }; sessionStorage.setItem(pendingKey, JSON.stringify(pending)); return result }}
    onStepChange={(step, settings) => request('/api/onboarding', { action: 'save', step, settings })}
    onFinishLater={() => navigate('/register')}
    onPublish={async settings => { await request('/api/onboarding', { action: 'save', step: 'publish', settings }); await request('/api/onboarding', { action: 'publish' }); navigate('/seller') }} />
}
