import { useEffect, useState } from 'react'
import { ArrowLeft } from 'lucide-react'
import { Link, Navigate, Route, Routes, useLocation } from 'react-router-dom'
import Navbar from './components/Navbar'
import Footer from './components/Footer'
import BottomNavigation from './components/BottomNavigation'
import { ShortcutsProvider } from './components/ShortcutsSheet'
import { VoraAssistantProvider } from './components/VoraAssistant'
import { SignInProvider } from './components/SignInSheet'
import Home from './pages/Home'
import AnalyticsTracker from './components/AnalyticsTracker'
import ConnectionStatus from './components/ConnectionStatus'
import BrandLoader from './components/BrandLoader'
import Marketplace from './pages/Marketplace'
import Stores from './pages/Stores'
import StorePage from './pages/StorePage'
import ProductPage from './pages/ProductPage'
import Cart from './pages/Cart'
import Checkout from './pages/Checkout'
import PaymentReturn from './pages/PaymentReturn'
import CommerceWorkspace from './pages/CommerceWorkspace'
import Register from './pages/Register'
import AccountForm from './pages/AccountForm'
import { ForgotPassword, ResetPassword } from './pages/PasswordRecovery'
import Saved from './pages/Saved'
import Wallet from './pages/Wallet'
import Seller from './pages/Seller'
import SellerOnboardingPage from './pages/SellerOnboardingPage'
import { SiteProvider, useSite } from './contexts/SiteContext'
import { CartProvider } from './contexts/CartContext'
import { SavedProvider } from './contexts/SavedContext'

function NotFoundPage() {
  return <main className="info-page section-shell"><span className="eyebrow line-label">404 · PAGE NOT FOUND</span><h1>We couldn’t find that page<span>.</span></h1><p>The page may have moved, or the address might be incorrect. Explore VoraMarket to find something new.</p><Link className="button button-dark" to="/marketplace">Explore the marketplace</Link> <Link className="text-link" to="/"><ArrowLeft size={16} aria-hidden="true"/> Back to home</Link></main>
}

function InformationPage({ title }) {
  return <main className="info-page section-shell"><span className="eyebrow line-label">VORA MARKET</span><h1>{title}</h1><p>We’re getting everything ready for launch. This information will be available soon.</p><p>For questions, please contact <a href="mailto:hello@voramarket.com">hello@voramarket.com</a>.</p><Link className="text-link" to="/"><ArrowLeft size={16} aria-hidden="true"/> Back to home</Link></main>
}

function RouteScroll() {
  const { pathname, hash } = useLocation()
  useEffect(() => {
    const frame = requestAnimationFrame(() => {
      if (hash) document.getElementById(decodeURIComponent(hash.slice(1)))?.scrollIntoView()
      else window.scrollTo(0, 0)
    })
    return () => cancelAnimationFrame(frame)
  }, [pathname, hash])
  return null
}

// The existing account endpoint supplies display state for the shared page layout.
function useLayoutAccount(locationKey, enabled) {
  const [account, setAccount] = useState(undefined)
  useEffect(() => {
    if (!enabled) { setAccount(undefined); return }
    let controller
    const refresh = () => {
      controller?.abort()
      controller = new AbortController()
      fetch('/api/account', { signal: controller.signal, cache: 'no-store' })
        .then(response => { if (!response.ok) throw new Error('Account unavailable'); return response.json() })
        .then(data => setAccount(data.user || null))
        .catch(error => { if (error.name !== 'AbortError') setAccount(null) })
    }
    refresh()
    window.addEventListener('vora:account-changed', refresh)
    window.addEventListener('focus', refresh)
    return () => {
      controller?.abort()
      window.removeEventListener('vora:account-changed', refresh)
      window.removeEventListener('focus', refresh)
    }
  }, [locationKey, enabled])
  return account
}

const publicPaths = new Set(['/', '/about', '/faq', '/privacy', '/terms', '/signin', '/register/buyer', '/forgot-password', '/reset-password'])

export default function App() {
  return <SiteProvider><CartProvider><SavedProvider><AppContent/></SavedProvider></CartProvider></SiteProvider>
}

function AppContent() {
  const { pathname, key } = useLocation()
  const { waitlistEnabled, adminAccess, loading, error, retrySettings } = useSite()
  const waitlistOnly = waitlistEnabled && !adminAccess
  const currentAccount = useLayoutAccount(key, !loading && !error && !waitlistOnly)
  const account = waitlistOnly ? null : currentAccount
  const onboarding = pathname === '/seller/onboarding' || pathname.startsWith('/seller/onboarding/')
  const publicPage = publicPaths.has(pathname)
  const showBottomNavigation = Boolean(account) && !publicPage
  const showPublicFooter = !onboarding && (publicPage || account === null)

  if (loading) return <BrandLoader/>
  if (error) return <main className="info-page section-shell"><span className="eyebrow line-label">VORA MARKET</span><h1>We’ll be right back<span>.</span></h1><p>We couldn’t check site availability. Please try again.</p><button type="button" className="button button-dark" onClick={retrySettings}>Try again</button></main>
  if (waitlistOnly && pathname !== '/') return <Navigate to="/" replace/>

  return <SignInProvider><VoraAssistantProvider account={account}><ShortcutsProvider account={account}>
    <AnalyticsTracker/><RouteScroll/><ConnectionStatus/>
    {!onboarding && <Navbar account={account}/>}
    <Routes>
      <Route path="/" element={<Home/>}/>
      <Route path="/marketplace" element={<Marketplace/>}/>
      <Route path="/stores" element={<Stores/>}/>
      <Route path="/store/:slug" element={<StorePage account={account}/>}/>
      <Route path="/product/:slug" element={<ProductPage/>}/>
      <Route path="/cart" element={<Cart/>}/>
      <Route path="/checkout" element={<Checkout account={account}/>}/>
      <Route path="/checkout/return" element={<PaymentReturn account={account}/>}/>
      <Route path="/saved" element={<Saved/>}/>
      <Route path="/wallet" element={<Wallet account={account}/>}/>
      <Route path="/register" element={<Register/>}/>
      <Route path="/register/buyer" element={<AccountForm mode="register"/>}/>
      <Route path="/signin" element={<AccountForm mode="signin"/>}/>
      <Route path="/forgot-password" element={<ForgotPassword/>}/>
      <Route path="/reset-password" element={<ResetPassword/>}/>
      <Route path="/seller" element={<Seller/>}/>
      <Route path="/account/orders" element={<CommerceWorkspace section="orders" account={account}/>}/>
      <Route path="/account/addresses" element={<CommerceWorkspace section="addresses" account={account}/>}/>
      <Route path="/account/reviews" element={<CommerceWorkspace section="reviews" account={account}/>}/>
      <Route path="/account/disputes" element={<CommerceWorkspace section="disputes" account={account}/>}/>
      <Route path="/seller/orders" element={<CommerceWorkspace seller section="orders" account={account}/>}/>
      <Route path="/seller/customers" element={<CommerceWorkspace seller section="customers" account={account}/>}/>
      <Route path="/seller/marketing" element={<CommerceWorkspace seller section="marketing" account={account}/>}/>
      <Route path="/seller/analytics" element={<CommerceWorkspace seller section="analytics" account={account}/>}/>
      <Route path="/seller/disputes" element={<CommerceWorkspace seller section="disputes" account={account}/>}/>
      <Route path="/seller/onboarding/*" element={<SellerOnboardingPage hasBottomNavigation={showBottomNavigation}/>}/>
      <Route path="/privacy" element={<InformationPage title="Privacy Policy"/>}/>
      <Route path="/terms" element={<InformationPage title="Terms of Service"/>}/>
      <Route path="*" element={<NotFoundPage/>}/>
    </Routes>
    {showPublicFooter && <Footer/>}
    {showBottomNavigation && <BottomNavigation account={account}/>}
  </ShortcutsProvider></VoraAssistantProvider></SignInProvider>
}
