import { ArrowRight, ArrowUpRight, Clock3, Coins, Plus, ReceiptText, Wallet as WalletIcon } from 'lucide-react'
import { Link } from 'react-router-dom'
import BrandLoader from '../components/BrandLoader'
import './Wallet.css'

export default function Wallet({ account }) {
  if (account === undefined) return <main className="buyer-wallet-page section-shell"><BrandLoader compact/></main>
  if (!account) return <main className="buyer-wallet-page section-shell"><section className="buyer-wallet-access"><span className="buyer-wallet-access-icon"><WalletIcon size={26} aria-hidden="true"/></span><h1>Your Vora wallet</h1><p>Sign in to view your wallet.</p><Link className="button button-dark" to="/signin">Sign in <ArrowRight size={16}/></Link></section></main>

  return <main className="buyer-wallet-page section-shell">
    <div className="buyer-wallet-heading"><span className="buyer-wallet-eyebrow">YOUR VORAMARKET WALLET</span><h1>Your wallet<span>.</span></h1><p>A place for your money and payments on VoraMarket.</p></div>
    <div className="buyer-wallet-layout">
      <section className="buyer-wallet-balance" aria-labelledby="wallet-balance-title">
        <div className="buyer-wallet-balance-top"><div className="buyer-wallet-balance-brand"><span><WalletIcon size={19} aria-hidden="true"/></span><strong>Vora wallet</strong></div><span className="buyer-wallet-status">Coming soon</span></div>
        <div className="buyer-wallet-balance-info"><span id="wallet-balance-title">Available balance</span><strong aria-label="Balance unavailable">₦ —</strong><p>NGN wallet funding and wallet payments are not available yet.</p></div>
        <div className="buyer-wallet-actions"><button type="button" disabled><Plus size={17} aria-hidden="true"/> Add money</button><button type="button" disabled><ArrowUpRight size={17} aria-hidden="true"/> Pay with wallet</button></div>
      </section>
      <section className="buyer-wallet-assets" aria-labelledby="wallet-assets-title"><div className="buyer-wallet-section-heading"><div><span className="buyer-wallet-eyebrow">YOUR ASSETS</span><h2 id="wallet-assets-title">Wallets</h2></div></div>
        <div className="buyer-wallet-asset"><span className="buyer-wallet-asset-icon naira" aria-hidden="true">₦</span><div><strong>Nigerian naira</strong><small>NGN</small></div><span className="buyer-wallet-asset-status">Coming soon</span></div>
        <div className="buyer-wallet-asset"><span className="buyer-wallet-asset-icon crypto"><Coins size={19} aria-hidden="true"/></span><div><strong>Cryptocurrency</strong><small>Coins to be announced</small></div><span className="buyer-wallet-asset-status">Not active</span></div>
      </section>
      <section className="buyer-wallet-activity" aria-labelledby="wallet-activity-title"><div className="buyer-wallet-section-heading"><div><span className="buyer-wallet-eyebrow">YOUR ACTIVITY</span><h2 id="wallet-activity-title">Recent transactions</h2></div><Clock3 size={19} aria-hidden="true"/></div><div className="buyer-wallet-empty"><span><ReceiptText size={22} aria-hidden="true"/></span><h3>Your activity will appear here</h3><p>Wallet transactions will show here when payments are available.</p><Link to="/marketplace">Explore the marketplace <ArrowRight size={15} aria-hidden="true"/></Link></div></section>
    </div>
  </main>
}
