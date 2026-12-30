import { ArrowLeft, ArrowRight, Wallet as WalletIcon } from 'lucide-react'
import { Link } from 'react-router-dom'
import BrandLoader from '../components/BrandLoader'
import AccountWallet from '../components/AccountWallet'
import '../components/Profile.css'
import './Wallet.css'

export default function Wallet({ account }) {
  if (account === undefined) return <main className="buyer-wallet-page section-shell"><BrandLoader compact/></main>
  if (!account) return <main className="buyer-wallet-page section-shell"><section className="buyer-wallet-access"><span className="buyer-wallet-access-icon"><WalletIcon size={26}/></span><h1>Your Vora wallet</h1><p>Sign in to view your wallet.</p><Link className="button button-dark" to="/signin">Sign in <ArrowRight size={16}/></Link></section></main>
  return <main className="profile-page section-shell"><div className="profile-shell"><Link className="market-back" to="/register"><ArrowLeft size={16}/> Back to account</Link><header className="profile-header"><div className="profile-avatar"><WalletIcon size={22}/></div><div><span>YOUR VORA WALLET</span><h1>Your wallet<b>.</b></h1><p>Balance and payment activity</p></div></header><AccountWallet tab="activities" showTabs={false}/></div></main>
}
