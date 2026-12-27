import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Link, useLocation } from 'react-router-dom'
import {
  Activity, Box, ChevronRight, Eye, FileText, Gift, Globe, Heart,
  LayoutDashboard, LayoutGrid, LayoutTemplate, LifeBuoy, Link2, LogOut, MapPin,
  Palette, Puzzle, ReceiptText, RotateCcw, Search, ShoppingBag, ShoppingCart,
  Star, Store, Tags, UserPlus, UserRound, Users, Wallet, X,
} from 'lucide-react'
import './ShortcutsSheet.css'

const ShortcutsContext = createContext(null)
const focusableSelector = 'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'

const sellerGroups = [
  { title: 'Frequent', items: [
    { title: 'Dashboard', description: 'Your business at a glance', icon: LayoutDashboard, to: '/seller' },
    { title: 'Products', description: 'Manage your listings', icon: Box, to: '/seller#vendor-products' },
    { title: 'Customers', description: 'Everyone who has ordered from you', icon: Users, to: '/seller/customers' },
    { title: 'Discounts', description: 'Codes and deals', icon: Tags, to: '/seller/marketing' },
    { title: 'Store Pulse', description: 'Your recent order activity', icon: Activity, to: '/seller/analytics' },
    { title: 'Refunds & Disputes', description: 'Manage customer support requests', icon: RotateCcw, to: '/seller/disputes' },
  ] },
  { title: 'Business', items: [
    { title: 'Orders', description: 'Track customer orders', icon: ReceiptText, to: '/seller/orders' },
    { title: 'Form Responses', description: 'What people sent through your forms', icon: FileText },
    { title: 'Apps & Integrations', description: 'Connect your business tools', icon: Puzzle },
  ] },
  { title: 'Marketing', items: [
    { title: 'Gift cards & rewards', description: 'Give buyers a reason to return', icon: Gift },
    { title: 'Affiliate links', description: 'Share links with your partners', icon: Link2 },
  ] },
  { title: 'Storefront', items: [
    { title: 'Store appearance', description: 'Customize your store', icon: Palette, to: '/seller#vendor-appearance' },
    { title: 'Discoverability', description: 'Add products to the marketplace', icon: Search, to: '/seller#vendor-products' },
    { title: 'Storefront Domains', description: 'Manage your store address', icon: Globe },
    { title: 'Marketplace visibility', description: 'Choose which products appear in the marketplace', icon: Eye, to: '/seller#vendor-products' },
    { title: 'Templates', description: 'Choose a storefront design', icon: LayoutTemplate, to: '/seller#vendor-appearance' },
    { title: 'Your Other Website', description: 'Connect an existing website', icon: Store },
  ] },
]

const buyerGroups = [
  { title: 'Frequent', items: [
    { title: 'Marketplace', description: 'Discover independent businesses', icon: ShoppingBag, to: '/marketplace' },
    { title: 'Saved products', description: 'Find your favourites', icon: Heart, to: '/saved' },
    { title: 'Shopping bag', description: 'Review your selected products', icon: ShoppingCart, to: '/cart' },
    { title: 'Orders', description: 'See your purchases', icon: ReceiptText, to: '/account/orders' },
  ] },
  { title: 'Your account', items: [
    { title: 'Wallet', description: 'See your Vora wallet', icon: Wallet, to: '/wallet' },
    { title: 'Account', description: 'View your account details', icon: UserRound, to: '/register' },
    { title: 'Addresses', description: 'Manage delivery addresses', icon: MapPin, to: '/account/addresses' },
    { title: 'Reviews', description: 'See your product reviews', icon: Star, to: '/account/reviews' },
  ] },
]

export function ShortcutsProvider({ account, children }) {
  const [open, setOpen] = useState(false)
  const { pathname } = useLocation()
  const close = useCallback(() => setOpen(false), [])

  useEffect(() => { setOpen(false) }, [pathname])
  useEffect(() => { if (!account) setOpen(false) }, [account])

  return <ShortcutsContext.Provider value={{ account, open, openSheet: () => setOpen(true) }}>
    {children}
    {open && account && <ShortcutsSheet account={account} onClose={close}/>}
  </ShortcutsContext.Provider>
}

export function ShortcutsTrigger({ className = '', showText = false }) {
  const context = useContext(ShortcutsContext)
  if (!context?.account) return null
  return <button type="button" className={className} aria-label="Open shortcuts" aria-haspopup="dialog" aria-expanded={context.open} aria-controls="account-shortcuts" onClick={context.openSheet}><LayoutGrid size={21} aria-hidden="true"/>{showText && <span>Menu</span>}</button>
}

function ShortcutCard({ item, index, onClose }) {
  const Icon = item.icon
  const contents = <><span className={`shortcuts-icon tone-${index % 4}`}><Icon size={19} aria-hidden="true"/></span><strong>{item.title}</strong><span className="shortcuts-description">{item.description}</span>{!item.to && <span className="shortcuts-soon">Coming soon</span>}</>
  return item.to
    ? <Link className="shortcuts-card" to={item.to} onClick={onClose}>{contents}</Link>
    : <div className="shortcuts-card is-unavailable">{contents}</div>
}

function ShortcutsSheet({ account, onClose }) {
  const dialog = useRef(null)
  const closeRef = useRef(onClose)
  closeRef.current = onClose
  const groups = account.role === 'seller' ? sellerGroups : buyerGroups

  useEffect(() => {
    const previousFocus = document.activeElement
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    dialog.current?.querySelector('button')?.focus()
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
    return () => {
      document.removeEventListener('keydown', onKeyDown)
      document.body.style.overflow = previousOverflow
      if (previousFocus?.isConnected) previousFocus.focus()
    }
  }, [])

  return createPortal(<div className="shortcuts-backdrop" onMouseDown={event => { if (event.target === event.currentTarget) onClose() }}>
    <section id="account-shortcuts" className="shortcuts-sheet" role="dialog" aria-modal="true" aria-labelledby="shortcuts-title" ref={dialog} tabIndex="-1">
      <div className="shortcuts-header"><span className="shortcuts-grab" aria-hidden="true"/><div><div><span className="shortcuts-kicker">VORAMARKET</span><h2 id="shortcuts-title">More<span>.</span></h2></div><button type="button" className="shortcuts-close" aria-label="Close shortcuts" onClick={onClose}><X size={20}/></button></div></div>
      <div className="shortcuts-content">
        {groups.map(group => <section className="shortcuts-group" key={group.title}><h3>{group.title}</h3><div className="shortcuts-grid">{group.items.map((item, index) => <ShortcutCard key={item.title} item={item} index={index} onClose={onClose}/>)}</div></section>)}
        <section className="shortcuts-group shortcuts-account"><h3>Account</h3><div className="shortcuts-rows">
          <div className="shortcuts-row is-unavailable"><span className="shortcuts-row-icon tone-1"><UserPlus size={17}/></span><span><strong>Refer & Earn</strong><small>Coming soon</small></span></div>
          <a className="shortcuts-row" href="mailto:hello@voramarket.com" onClick={onClose}><span className="shortcuts-row-icon tone-2"><LifeBuoy size={17}/></span><span><strong>Support</strong><small>Contact the VoraMarket team</small></span><ChevronRight size={17}/></a>
          {account.role === 'seller' && <div className="shortcuts-row is-unavailable"><span className="shortcuts-row-icon tone-0"><Star size={17}/></span><span><strong>Plans</strong><small>Coming soon</small></span></div>}
          <Link className="shortcuts-row shortcuts-logout" to="/register#sign-out" onClick={onClose}><span className="shortcuts-row-icon"><LogOut size={17}/></span><span><strong>Log out</strong><small>Open your account to sign out</small></span><ChevronRight size={17}/></Link>
        </div></section>
      </div>
    </section>
  </div>, document.body)
}
