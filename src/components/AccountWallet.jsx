import { useCallback, useEffect, useState } from 'react'
import { ArrowDownLeft, ArrowUpRight, Clock3, Plus, RefreshCw } from 'lucide-react'
import { fundWallet, getPayment, getWallet } from '../services/api'

const money = value => new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(Number(value || 0) / 100)
const amountLabel = (value, currency) => new Intl.NumberFormat('en-NG', { style: 'currency', currency: currency || 'NGN' }).format(Number(value || 0) / 100)

export default function AccountWallet({ tab = 'account', showTabs = true, onTabChange }) {
  const [selected, setSelected] = useState(tab)
  const [wallet, setWallet] = useState(null), [error, setError] = useState(''), [loading, setLoading] = useState(true)
  const [funding, setFunding] = useState(false), [amount, setAmount] = useState(''), [busy, setBusy] = useState(false)
  const [fundingMessage, setFundingMessage] = useState('')
  const refresh = useCallback(async () => {
    setError('')
    try { setWallet((await getWallet()).wallet) } catch (err) { setError(err.message) } finally { setLoading(false) }
  }, [])
  useEffect(() => { refresh() }, [refresh])
  useEffect(() => {
    const params = new URLSearchParams(window.location.search)
    if (params.get('funding') !== 'return') return
    let request = null
    try { request = JSON.parse(sessionStorage.getItem('vora-wallet-funding') || 'null') } catch {}
    const reference = request?.reference || params.get('checkout_id')
    if (!reference) return
    let cancelled = false, timer, attempts = 0
    setFundingMessage('Checking your payment confirmation…')
    const check = async () => {
      try {
        const { payment } = await getPayment(reference)
        if (cancelled) return
        await refresh()
        if (cancelled) return
        if (['paid', 'failed', 'review'].includes(payment.status)) {
          sessionStorage.removeItem('vora-wallet-funding')
          setFundingMessage(payment.status === 'paid' ? 'Payment confirmed. Your wallet balance has been updated.' : payment.status === 'failed' ? 'The payment was not completed.' : 'Your payment needs review. Please contact support.')
          return
        }
        attempts += 1
        if (attempts < 8) timer = window.setTimeout(check, 4000)
        else setFundingMessage('Your payment is awaiting confirmation. Refresh your wallet to check again.')
      } catch {
        if (!cancelled) setFundingMessage('Your payment is awaiting confirmation. Refresh your wallet to check again.')
      }
    }
    check()
    return () => { cancelled = true; window.clearTimeout(timer) }
  }, [refresh])
  async function startFunding(event) {
    event.preventDefault(); setBusy(true); setError(''); setFundingMessage('')
    try {
      let request
      try { request = JSON.parse(sessionStorage.getItem('vora-wallet-funding') || 'null') } catch {}
      if (request?.reference && request.amount === amount) {
        const previous = await getPayment(request.reference)
        if (['paid', 'failed', 'review'].includes(previous.payment.status)) request = null
      }
      if (!request || request.amount !== amount) {
        if (!globalThis.crypto?.randomUUID) throw new Error('A secure browser is required to fund your wallet.')
        request = { amount, key: globalThis.crypto.randomUUID() }
      }
      sessionStorage.setItem('vora-wallet-funding', JSON.stringify(request))
      const { payment } = await fundWallet(amount, request.key)
      request.reference = payment.reference
      sessionStorage.setItem('vora-wallet-funding', JSON.stringify(request))
      if (payment.status === 'pending' && payment.checkout_url) window.location.assign(payment.checkout_url)
      else if (payment.status === 'paid' || payment.status === 'failed') { sessionStorage.removeItem('vora-wallet-funding'); await refresh(); setFunding(false) }
      else { await refresh(); setError('Your funding request is being checked. Please do not submit another payment; contact support if it does not update.') }
    } catch (err) { setError(err.message) } finally { setBusy(false) }
  }
  const pending = wallet?.pending_minor || 0
  return <div className="profile-wallet">
    <div className="profile-balance-grid"><div className="profile-balance"><span>Available balance</span><strong>{wallet ? money(wallet.balance_minor) : '—'}</strong><small>{wallet?.mode === 'sandbox' ? 'Sandbox balance' : 'NGN wallet'}</small></div><div className="profile-balance profile-balance-pending"><span>Pending funding</span><strong>{wallet ? money(pending) : '—'}</strong><small>Awaiting confirmation</small></div></div>
    <div className="profile-wallet-actions"><button className="profile-fund-button" type="button" disabled={!wallet?.funding_enabled} onClick={() => setFunding(!funding)}><Plus size={16}/> Fund wallet</button><button className="profile-refresh" type="button" onClick={refresh} disabled={loading}><RefreshCw size={15}/> Refresh</button></div>
    {wallet && !wallet.funding_enabled && <p className="profile-wallet-note">Wallet funding is being prepared.</p>}
    {funding && <form className="profile-fund-form" onSubmit={startFunding}><label>Amount in naira<input type="number" min="1" max="1000000" step="0.01" required value={amount} onChange={event => setAmount(event.target.value)} placeholder="e.g. 2000"/></label><p>You’ll choose a payment method on Bachs. Your wallet updates after payment is confirmed.</p><button className="profile-fund-button" disabled={busy}>{busy ? 'Opening checkout…' : 'Continue to payment'}</button></form>}
    {fundingMessage && <p className="profile-wallet-note" role="status">{fundingMessage}</p>}
    {error && <p className="profile-wallet-error" role="alert">{error}</p>}
    {showTabs && <div className="profile-tabs" role="tablist" aria-label="Profile sections"><button role="tab" aria-selected={selected === 'account'} onClick={() => { setSelected('account'); onTabChange?.('account') }}>Account</button><button role="tab" aria-selected={selected === 'activities'} onClick={() => { setSelected('activities'); onTabChange?.('activities') }}>Activities</button></div>}
    {selected === 'activities' && <section className="profile-activity" aria-label="Payment activity"><div className="profile-section-title"><h2>Activities</h2><Clock3 size={18}/></div>{loading ? <p>Loading activity…</p> : !wallet ? <p>Activity is unavailable. Try refreshing.</p> : !wallet.activities.length ? <p>Your payments and wallet funding will appear here.</p> : <ul>{wallet.activities.map(item => <li key={item.reference}><span className="profile-activity-icon">{item.type === 'deposit' ? <ArrowDownLeft size={18}/> : <ArrowUpRight size={18}/>}</span><span className="profile-activity-info"><strong>{item.type === 'deposit' ? 'Wallet funding' : item.provider === 'wallet' ? 'Wallet purchase' : 'Order payment'}</strong><small>{new Date(item.created_at.replace(' ', 'T')).toLocaleDateString()} · {item.status}</small></span><span className="profile-activity-amount">{item.type === 'deposit' ? '+' : '−'}{amountLabel(item.amount_minor, item.currency)}</span></li>)}</ul>}</section>}
  </div>
}
