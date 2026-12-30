import { useEffect, useRef, useState } from 'react'
import { CheckCircle2, Clock3, ShieldCheck } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import { useCart } from '../contexts/CartContext'
import { getPayment, verifyPayment } from '../services/api'
import './CommercePages.css'

export default function PaymentReturn({ account }) {
  const { search } = useLocation()
  const params = new URLSearchParams(search)
  let savedReference = ''
  try { savedReference = JSON.parse(sessionStorage.getItem('vora-checkout-request') || 'null')?.reference || '' } catch {}
  const reference = params.get('reference') || params.get('paymentReference') || params.get('checkout_id') || savedReference
  const { items, clear } = useCart()
  const [payment, setPayment] = useState(null), [busy, setBusy] = useState(false), [error, setError] = useState('')
  const started = useRef(false)

  async function refresh() {
    if (!reference) { setError('We could not find a payment reference. Check your orders for the latest status.'); return }
    setBusy(true); setError('')
    try {
      const result = await verifyPayment(reference)
      setPayment(result.payment)
      if (result.payment.status === 'paid' || result.payment.status === 'failed') {
        try {
          const saved = JSON.parse(sessionStorage.getItem('vora-checkout-request') || 'null')
          if (saved?.key === result.payment.checkout_key) {
            if (result.payment.status === 'paid' && JSON.stringify(saved.items) === JSON.stringify(items.map(({ id, quantity, price_minor, currency }) => ({ id, quantity, price_minor, currency })))) clear()
            sessionStorage.removeItem('vora-checkout-request')
          }
        } catch {}
      }
    } catch (err) {
      setError(err.message)
      try { setPayment((await getPayment(reference)).payment) } catch {}
    } finally { setBusy(false) }
  }
  useEffect(() => {
    if (account && !started.current) { started.current = true; refresh() }
  }, [account, reference])

  const heading = payment?.status === 'paid' ? 'Payment confirmed' : payment?.status === 'failed' ? 'Payment was not completed' : payment?.status === 'review' ? 'Payment needs review' : 'Checking your payment'
  const description = payment?.status === 'paid' ? 'Your payment is confirmed. Your orders are ready for the stores to process.' : payment?.status === 'failed' ? 'This payment has expired or failed. The reserved items have been released, and you can try checkout again.' : payment?.status === 'review' ? 'We need to review this payment before your orders can be processed. Please contact support with your payment reference.' : payment && !payment.checkout_url ? 'Your payment session is being checked. Please do not place the order again. If it does not update, contact support with the reference.' : 'Your payment has not been confirmed yet. If you completed payment, check again shortly; please don’t make a second payment.'
  return <main className="commerce-page section-shell"><section className="commerce-empty commerce-payment-result">
    {payment?.status === 'paid' ? <CheckCircle2 size={32}/> : payment?.status === 'review' ? <ShieldCheck size={32}/> : <Clock3 size={32}/>}
    <span className="market-eyebrow">SECURE CHECKOUT</span><h1>{heading}<span>.</span></h1>
    {!account && account !== undefined ? <p>Sign in with the account used for checkout, then open your orders to check the payment.</p> : <p>{description}</p>}
    {reference && <p className="commerce-payment-reference">Reference: {reference}</p>}
    {error && <p className="commerce-alert" role="alert">{error}</p>}
    <div className="commerce-form-actions">
      {!account && account !== undefined ? <Link className="button button-dark" to="/signin">Sign in</Link> : <><button className="button button-dark" onClick={refresh} disabled={busy}>{busy ? 'Checking…' : 'Check payment status'}</button>{payment?.status === 'pending' && payment.checkout_url && <a className="workspace-outline" href={payment.checkout_url}>Continue payment</a>}<Link className="workspace-outline" to="/account/orders">View orders</Link>{payment && payment.status !== 'paid' && payment.status !== 'failed' && <Link className="workspace-outline" to="/account/disputes">Get help</Link>}</>}
    </div>
  </section></main>
}
