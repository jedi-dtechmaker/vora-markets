import { useEffect, useState } from 'react'
import { ArrowLeft, MapPin, ShieldCheck } from 'lucide-react'
import { Link, useNavigate } from 'react-router-dom'
import AddressForm from '../components/AddressForm'
import { formatPrice } from '../components/ProductCard'
import { useCart } from '../contexts/CartContext'
import { getOrders, updateOrders } from '../services/api'
import './CommercePages.css'

function checkoutKey() {
  if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID()
  if (!globalThis.crypto?.getRandomValues) throw new Error('A secure browser is required to submit an order.')
  const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16))
  const hex = Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('')
  return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-')
}

export default function Checkout({ account }) {
  const { items, clear } = useCart()
  const navigate = useNavigate()
  const [addresses, setAddresses] = useState([]), [selected, setSelected] = useState(''), [paymentMethod, setPaymentMethod] = useState('offline')
  const [walletEnabled, setWalletEnabled] = useState(false), [useWallet, setUseWallet] = useState(false)
  const [loading, setLoading] = useState(true), [editing, setEditing] = useState(false), [busy, setBusy] = useState(false), [error, setError] = useState(''), [code, setCode] = useState('')
  useEffect(() => {
    if (!account) { if (account === null) setLoading(false); return }
    const controller = new AbortController()
    getOrders('', controller.signal).then(data => { setAddresses(data.addresses); setSelected(String(data.addresses[0]?.id || '')); setPaymentMethod(data.payment_method || 'offline'); setWalletEnabled(Boolean(data.wallet_enabled)) }).catch(err => { if (err.name !== 'AbortError') setError(err.message) }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [account])
  const totals = items.reduce((sum, item) => ({ ...sum, [item.currency]: (sum[item.currency] || 0) + item.price_minor * item.quantity }), {})
  async function saveAddress(fields) {
    setBusy(true); setError('')
    try {
      const result = await updateOrders({ action: 'save_address', ...fields })
      const data = await getOrders()
      setAddresses(data.addresses); setSelected(String(result.id)); setEditing(false)
    } catch (err) { setError(err.message) } finally { setBusy(false) }
  }
  async function submit(event) {
    event.preventDefault(); setBusy(true); setError('')
    const orderItems = items.map(({ id, quantity, price_minor, currency }) => ({ id, quantity, price_minor, currency }))
    const fingerprint = JSON.stringify({ items: orderItems, address_id: selected, discount_code: code.trim().toUpperCase(), payment_method: useWallet ? 'wallet' : paymentMethod })
    let request = null
    try { request = JSON.parse(sessionStorage.getItem('vora-checkout-request') || 'null') } catch {}
    try {
      if (!request || request.fingerprint !== fingerprint) {
        request = { fingerprint, key: checkoutKey(), items: orderItems }
      }
      request.items ||= orderItems
      if (paymentMethod !== 'offline') {
        try {
          sessionStorage.setItem('vora-checkout-request', JSON.stringify(request))
          if (!sessionStorage.getItem('vora-checkout-request')) throw new Error('Storage is unavailable.')
        } catch { throw new Error('Please allow session storage in your browser to use secure checkout.') }
      } else {
        try { sessionStorage.setItem('vora-checkout-request', JSON.stringify(request)) } catch {}
      }
      const result = await updateOrders({ action: 'checkout', checkout_key: request.key, items: orderItems, address_id: selected, discount_code: code, payment_method: useWallet ? 'wallet' : paymentMethod })
      if (result.payment?.status === 'paid' && useWallet) {
        try { sessionStorage.removeItem('vora-checkout-request') } catch {}
        clear(); navigate('/account/orders', { state: { ordered: true } })
      } else if (result.payment) {
        try { sessionStorage.setItem('vora-checkout-request', JSON.stringify({ ...request, reference: result.payment.reference })) } catch {}
        if (result.payment.status === 'pending' && result.payment.checkout_url) window.location.assign(result.payment.checkout_url)
        else navigate(`/checkout/return?reference=${encodeURIComponent(result.payment.reference)}`)
      } else {
        try { sessionStorage.removeItem('vora-checkout-request') } catch {}
        clear(); navigate('/account/orders', { state: { ordered: true } })
      }
    } catch (err) { setError(err.message) } finally { setBusy(false) }
  }
  if (account === undefined || loading) return <main className="commerce-page section-shell"><p role="status">Loading checkout…</p></main>
  if (!account) return <main className="commerce-page section-shell"><div className="commerce-empty"><h1>Sign in to continue</h1><p>Your delivery details and orders will stay with your account.</p><Link className="button button-dark" to="/signin">Sign in</Link></div></main>
  if (!items.length) return <main className="commerce-page section-shell"><div className="commerce-empty"><h1>Your bag is empty</h1><p>Add a product before placing an order.</p><Link className="button button-dark" to="/marketplace">Explore products</Link></div></main>
  return <main className="commerce-page section-shell">
    <Link className="market-back" to="/cart"><ArrowLeft size={16}/> Back to bag</Link>
    <div className="commerce-heading"><span className="market-eyebrow">YOUR ORDER</span><h1>Let’s get it to you<span>.</span></h1><p>Choose a delivery address and review your items before checkout.</p></div>
    {error && <p className="commerce-alert" role="alert">{error}</p>}
    <div className="commerce-checkout-grid"><section className="commerce-card"><div className="commerce-card-title"><div><span className="commerce-icon"><MapPin size={20}/></span><h2>Delivery address</h2></div>{!editing && <button className="commerce-link-button" type="button" onClick={() => setEditing(true)}>+ Add address</button>}</div>
      {editing ? <AddressForm onSave={saveAddress} busy={busy} onCancel={() => setEditing(false)}/> : addresses.length ? <div className="commerce-address-list">{addresses.map(address => <label className={`commerce-address-choice ${selected === String(address.id) ? 'selected' : ''}`} key={address.id}><input type="radio" name="address" value={address.id} checked={selected === String(address.id)} onChange={event => setSelected(event.target.value)}/><span><strong>{address.recipient}</strong><small>{address.address_line}, {address.city}, {address.region}, {address.country}</small><small>{address.phone}</small></span></label>)}</div> : <div className="commerce-empty-inline"><p>Add a delivery address to continue.</p><button className="workspace-outline" type="button" onClick={() => setEditing(true)}>Add address</button></div>}
    </section><aside className="commerce-card commerce-summary"><h2>Order summary</h2>{items.map(item => <div className="commerce-summary-row" key={item.id}><span>{item.name} × {item.quantity}</span><strong>{formatPrice(item.price_minor * item.quantity, item.currency)}</strong></div>)}<div className="commerce-summary-total">{Object.entries(totals).map(([currency, total]) => <div className="commerce-summary-row" key={currency}><span>Subtotal ({currency})</span><strong>{formatPrice(total, currency)}</strong></div>)}</div>
      <form onSubmit={submit}><label className="commerce-code-label">Discount code <span>Optional</span><input value={code} maxLength={32} onChange={event => setCode(event.target.value)} placeholder="Enter a store code"/></label><p className="commerce-hint">Active codes apply to matching stores. Your order will show any discount.</p>{walletEnabled && Object.keys(totals).every(currency => currency === 'NGN') && <label className="commerce-wallet-choice"><input type="checkbox" checked={useWallet} onChange={event => setUseWallet(event.target.checked)}/> Pay from my NGN wallet</label>}<div className="commerce-payment-note"><ShieldCheck size={18}/>{useWallet ? <p><strong>Pay from your Vora wallet.</strong> The final total will be deducted from your balance when you place the order.</p> : paymentMethod !== 'offline' ? <p><strong>Secure payment with {paymentMethod === 'bachs' ? 'Bachs' : 'Monnify'}.</strong> Your final item total, including any discount, appears on the payment page. Delivery charges are arranged separately with each seller.</p> : <p><strong>No payment is collected now.</strong> The seller will confirm availability, delivery charges and payment arrangements with you.</p>}</div><button className="button button-dark commerce-submit" disabled={busy || !selected || editing}>{busy ? 'Preparing checkout…' : useWallet ? 'Pay with wallet' : paymentMethod !== 'offline' ? 'Continue to payment' : 'Send order request'}</button></form>
    </aside></div>
  </main>
}
