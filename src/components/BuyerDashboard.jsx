import { useState } from 'react'
import { ArrowRight, ChevronRight, Heart, LifeBuoy, LogOut, MapPin, Package, ShoppingBag, Star, Store, UserRound } from 'lucide-react'
import { Link } from 'react-router-dom'
import AccountWallet from './AccountWallet'
import './Workspace.css'
import './Profile.css'

export default function BuyerDashboard({ user, onSignOut, busy, error }) {
  const [tab, setTab] = useState('account')
  return <main className="profile-page section-shell"><div className="profile-shell">
    <header className="profile-header"><div className="profile-avatar"><UserRound size={23}/></div><div><span>YOUR ACCOUNT</span><h1>Hello, {user.name}<b>.</b></h1><p>{user.email}</p></div></header>
    {error && <p className="profile-wallet-error" role="alert">{error}</p>}
    <AccountWallet onTabChange={setTab}/>
    {tab === 'account' && <section className="profile-links"><h2>Account</h2>
      {user.role === 'seller' && <Link to="/seller"><Store size={19}/><span>Seller dashboard</span><ChevronRight size={17}/></Link>}
      <Link to="/account/orders"><Package size={19}/><span>My orders</span><ChevronRight size={17}/></Link>
      <Link to="/account/addresses"><MapPin size={19}/><span>Delivery addresses</span><ChevronRight size={17}/></Link>
      <Link to="/saved"><Heart size={19}/><span>Saved products</span><ChevronRight size={17}/></Link>
      <Link to="/account/reviews"><Star size={19}/><span>My reviews</span><ChevronRight size={17}/></Link>
      <Link to="/marketplace"><ShoppingBag size={19}/><span>Continue shopping</span><ArrowRight size={17}/></Link>
      <a href="mailto:hello@voramarket.com"><LifeBuoy size={19}/><span>Help and support</span><ChevronRight size={17}/></a>
      <button id="sign-out" type="button" onClick={onSignOut} disabled={busy}><LogOut size={19}/><span>{busy ? 'Signing out…' : 'Sign out'}</span><ChevronRight size={17}/></button>
    </section>}
  </div></main>
}
