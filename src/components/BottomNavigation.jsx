import { LayoutGrid, ShoppingBag, ShoppingCart, UserRound, Wallet } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import { useCart } from '../contexts/CartContext'
import './BottomNavigation.css'

export default function BottomNavigation({ account }) {
  const { pathname } = useLocation()
  const { count } = useCart()
  if (!account) return null

  const seller = account.role === 'seller'
  const items = [
    seller
      ? { label: 'Dashboard', icon: LayoutGrid, to: '/seller', active: pathname === '/seller' || pathname.startsWith('/seller/') }
      : { label: 'Wallet', icon: Wallet, to: '/wallet', active: pathname === '/wallet' },
    { label: 'Shop', icon: ShoppingBag, to: '/marketplace', active: ['/marketplace', '/stores', '/saved'].includes(pathname) || pathname.startsWith('/store/') || pathname.startsWith('/product/') },
    { label: 'Cart', icon: ShoppingCart, to: '/cart', active: pathname === '/cart', count },
    { label: 'Account', icon: UserRound, to: '/register', active: pathname === '/register' || pathname.startsWith('/profile') },
  ]
  return <><div className="bottom-navigation-space" aria-hidden="true"/><nav className="bottom-navigation" aria-label="Account navigation">{items.map(({ label, icon: Icon, to, active, count: badge }) => <Link key={label} to={to} className={active ? 'active' : ''} aria-label={badge > 0 ? `${label}, ${badge} ${badge === 1 ? 'item' : 'items'}` : label} aria-current={active ? 'page' : undefined}><span className="bottom-navigation-icon"><Icon size={20} aria-hidden="true"/>{badge > 0 && <span className="bottom-navigation-badge" aria-hidden="true">{badge > 99 ? '99+' : badge}</span>}</span><span className="bottom-navigation-label" aria-hidden="true">{label}</span></Link>)}</nav></>
}
