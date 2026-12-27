import { Wallet } from 'lucide-react'
import './WalletOption.css'

export default function WalletOption({ dashboard = false }) {
  return <div className={`wallet-option${dashboard ? ' wallet-option-dashboard' : ''}`}>
    {dashboard && <div className="wallet-option-copy"><strong>Wallet</strong><span>Connect a wallet to your Vora account in the future.</span></div>}
    <button className="wallet-option-button" type="button" disabled>
      <Wallet size={18} aria-hidden="true"/>
      <span>{dashboard ? 'Connect wallet' : 'Continue with wallet'}</span>
      <small>Coming soon</small>
    </button>
  </div>
}
