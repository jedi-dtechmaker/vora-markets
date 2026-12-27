import { useEffect, useState } from 'react'
import { ArrowRight, Heart, Menu, ShoppingBag, X } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import Brand from './Brand'
import { useSite } from '../contexts/SiteContext'
import { useCart } from '../contexts/CartContext'
import { useSaved } from '../contexts/SavedContext'
import { ShortcutsTrigger } from './ShortcutsSheet'
import { AssistantTrigger } from './VoraAssistant'

const links = [['Marketplace', '/marketplace'], ['Stores', '/stores'], ['Accounts', '/register'], ['About', '/#about'], ['FAQ', '/#faq']]

export default function Navbar({ account }) {
  const [open, setOpen] = useState(false)
  const [scrolled, setScrolled] = useState(false)
  const location = useLocation()
  const isHome = location.pathname === '/'
  const { waitlistEnabled, adminAccess } = useSite()
  const waitlistOnly = waitlistEnabled && !adminAccess
  const visibleLinks = waitlistOnly ? links.filter(([, href]) => href.startsWith('/#')) : links
  const { count } = useCart()
  const { count: savedCount } = useSaved()
  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 10)
    onScroll()
    window.addEventListener('scroll', onScroll)
    return () => window.removeEventListener('scroll', onScroll)
  }, [])
  useEffect(() => setOpen(false), [location.pathname])
  return <header className={`site-header ${isHome ? 'nav-home' : ''} ${scrolled ? 'is-scrolled' : ''}`}>
    {!isHome && account === undefined ? <div className="nav-wrap nav-wrap-signed-in" aria-busy="true"><span/><Brand/><span/></div> : !isHome && account ? <div className="nav-wrap nav-wrap-signed-in">
      <AssistantTrigger/>
      <Brand/>
      <ShortcutsTrigger className="account-menu-trigger"/>
    </div> : <>
    <div className="nav-wrap">
      <Brand/>
      <nav className="desktop-nav" aria-label="Main navigation">
        {visibleLinks.map(([label, href]) => <Link key={label} to={href}>{label}</Link>)}
      </nav>
      <div className="nav-actions">
        {!waitlistOnly && <><Link className="nav-cart nav-shopping-action" to="/saved" aria-label={`Saved products, ${savedCount} ${savedCount === 1 ? 'item' : 'items'}`}><Heart size={20}/>{savedCount > 0 && <span>{savedCount}</span>}</Link>
        <Link className="nav-cart nav-shopping-action" to="/cart" aria-label={`Shopping bag, ${count} ${count === 1 ? 'item' : 'items'}`}><ShoppingBag size={20}/>{count > 0 && <span>{count}</span>}</Link></>}
        {isHome && (waitlistOnly ? <a className="button nav-account" href="#waitlist">Join Waitlist</a> : account !== undefined && <Link className="button nav-account" to={account?.role === 'seller' ? '/seller' : '/register'}>{account ? account.role === 'seller' ? 'Dashboard' : 'Account' : 'Sign up'}</Link>)}
        {!isHome && (waitlistEnabled ? <Link className="button button-dark nav-cta" to="/#waitlist">Join Waitlist <ArrowRight size={16}/></Link> : <Link className="button button-dark nav-cta" to="/marketplace">Explore marketplace <ArrowRight size={16}/></Link>)}
        <button className="menu-toggle" onClick={() => setOpen(!open)} aria-label={open ? 'Close menu' : 'Open menu'} aria-expanded={open} aria-controls="mobile-nav">{open ? <X/> : <Menu/>}</button>
      </div>
    </div>
    <nav id="mobile-nav" className={`mobile-nav ${open ? 'open' : ''}`} aria-label="Mobile navigation">
      {visibleLinks.map(([label, href]) => <Link key={label} to={href} onClick={() => setOpen(false)}>{label}</Link>)}
      {waitlistEnabled && <Link to="/#waitlist" onClick={() => setOpen(false)}>Join Waitlist <ArrowRight size={16}/></Link>}
    </nav>
    </>}
  </header>
}
