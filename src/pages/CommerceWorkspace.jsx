import { useCallback, useEffect, useMemo, useState } from 'react'
import { BarChart3, Box, LayoutDashboard, MapPin, Megaphone, Package, ReceiptText, Star, Store, Users } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import AddressForm from '../components/AddressForm'
import { formatPrice } from '../components/ProductCard'
import { getOrders, updateOrders } from '../services/api'
import '../components/Workspace.css'
import './CommercePages.css'

const buyerLinks = [
  { to: '/account/orders', label: 'Orders', icon: Package },
  { to: '/account/addresses', label: 'Addresses', icon: MapPin },
  { to: '/account/reviews', label: 'Reviews', icon: Star },
  { to: '/account/disputes', label: 'Support requests', icon: ReceiptText },
]
const sellerLinks = [
  { to: '/seller/orders', label: 'Orders', icon: ReceiptText },
  { to: '/seller/customers', label: 'Customers', icon: Users },
  { to: '/seller/marketing', label: 'Discounts', icon: Megaphone },
  { to: '/seller/analytics', label: 'Analytics', icon: BarChart3 },
  { to: '/seller/disputes', label: 'Disputes', icon: ReceiptText },
]
const titleMap = { orders: 'Orders', addresses: 'Delivery addresses', reviews: 'Your reviews', customers: 'Customers', marketing: 'Discounts', analytics: 'Store analytics', disputes: 'Order support' }
const descriptions = {
  orders: 'Keep track of your orders and their payment and delivery progress.', addresses: 'Save the delivery details you use most.',
  reviews: 'Share your experience with products you have received.', customers: 'See the people who have ordered from your store.',
  marketing: 'Create discount codes for your customers.', analytics: 'Explore activity from your most recent orders.',
  disputes: 'Manage questions and issues about an order.',
}

function OrderCard({ order, seller, onUpdate, busy }) {
  const next = { pending: ['confirmed', 'cancelled'], confirmed: ['shipped', 'cancelled'], shipped: ['delivered'] }
  const paymentStatus = order.payment_status || 'offline'
  const paymentReady = paymentStatus === 'offline' || paymentStatus === 'paid'
  const actions = paymentReady ? (seller ? (next[order.status] || []) : order.status === 'pending' ? ['cancelled'] : []).filter(status => paymentStatus !== 'paid' || status !== 'cancelled') : []
  const paymentLabels = { offline: 'Arranged with seller', initializing: 'Starting', pending: 'Awaiting confirmation', paid: 'Paid', failed: 'Failed or expired', review: 'Needs review' }
  const actionLabel = { confirmed: 'Confirm order', shipped: 'Mark shipped', delivered: 'Mark delivered', cancelled: 'Cancel order' }
  return <article className="commerce-order-card"><div className="commerce-order-top"><div><span className="commerce-overline">ORDER #{order.id} · {new Date(order.created_at.replace(' ', 'T') + 'Z').toLocaleDateString()}</span><h3>{seller ? order.buyer_name : order.store_name}</h3><p>{seller ? order.buyer_email : <>Sold by <Link to={`/store/${encodeURIComponent(order.store_slug)}`}>{order.store_name}</Link></>}</p></div><span className={`commerce-status status-${order.status}`}>{order.status}</span></div>
    <div className="commerce-order-items">{order.items.map(item => <div key={item.id}><Link to={`/product/${encodeURIComponent(item.product_slug)}`}>{item.product_name}</Link><span>× {item.quantity}</span><strong>{formatPrice(Number(item.unit_price_minor) * Number(item.quantity), order.currency)}</strong></div>)}</div>
    <div className="commerce-order-total"><span>{Number(order.discount_minor) > 0 ? `Discount ${order.discount_code}: −${formatPrice(Number(order.discount_minor), order.currency)} · ` : ''}Items total</span><strong>{formatPrice(Number(order.subtotal_minor) - Number(order.discount_minor), order.currency)}</strong></div>
    <p className="commerce-order-delivery"><MapPin size={15}/> {order.recipient} · {order.phone}<br/>{order.address_line}, {order.city}, {order.region}, {order.country}</p>
    <p className="commerce-hint"><strong>Payment: {paymentLabels[paymentStatus] || 'Needs review'}.</strong> {paymentStatus === 'offline' ? 'Payment and delivery charges are arranged with the seller.' : 'Delivery charges are arranged separately with the seller.'} {!seller && order.payment_reference && paymentStatus !== 'paid' && paymentStatus !== 'failed' && <Link to={`/checkout/return?reference=${encodeURIComponent(order.payment_reference)}`}>Check payment. </Link>}{!seller && <Link to="/account/disputes" state={{ orderId: order.id }}>Need help with this order?</Link>}</p>
    {(actions.length > 0 || (!seller && order.status === 'delivered')) && <div className="commerce-order-actions">{actions.map(status => <button key={status} className={status === 'cancelled' ? 'workspace-outline' : 'button button-dark'} type="button" disabled={busy} onClick={() => onUpdate({ action: 'update_order', id: order.id, status, as: seller ? 'seller' : 'buyer' }, 'Order updated.')}>{actionLabel[status]}</button>)}{!seller && order.status === 'delivered' && <Link className="workspace-outline" to="/account/reviews">Review products</Link>}</div>}
  </article>
}

function ReviewForm({ item, onUpdate, busy }) {
  return <form className="commerce-review-form" onSubmit={event => { event.preventDefault(); const form = event.currentTarget; onUpdate({ action: 'save_review', item_id: item.id, rating: form.rating.value, body: form.body.value }, 'Review saved.') }}>
    <div><h3>{item.product_name}</h3><p>{item.review_id ? 'Update your review' : 'You can review this delivered product.'}</p>{item.review_id && Number(item.review_visible) === 0 && <p>Your review is hidden by a moderator.</p>}</div>
    <label>Rating<select name="rating" defaultValue={item.rating || '5'}>{[5, 4, 3, 2, 1].map(value => <option value={value} key={value}>{value} {value === 1 ? 'star' : 'stars'}</option>)}</select></label>
    <label>Review<textarea name="body" rows="3" maxLength="2000" defaultValue={item.review_body || ''} required/></label>
    <div className="commerce-form-actions"><button className="button button-dark" disabled={busy}>Save review</button>{item.review_id && <button className="workspace-outline" type="button" disabled={busy} onClick={() => onUpdate({ action: 'delete_review', item_id: item.id }, 'Review removed.')}>Remove</button>}</div>
  </form>
}

export default function CommerceWorkspace({ section, seller = false, account }) {
  const [data, setData] = useState(null), [loading, setLoading] = useState(true), [error, setError] = useState(''), [notice, setNotice] = useState(''), [busy, setBusy] = useState(false)
  const [editing, setEditing] = useState(null)
  const location = useLocation()
  const links = seller ? sellerLinks : buyerLinks
  const load = useCallback(async signal => { const result = await getOrders(seller ? 'seller' : '', signal); setData(result) }, [seller])
  useEffect(() => {
    if (account === undefined) return
    if (!account) { setLoading(false); return }
    const controller = new AbortController(); setLoading(true); setError('')
    load(controller.signal).catch(err => { if (err.name !== 'AbortError') setError(err.message) }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [account, load])
  useEffect(() => { if (location.state?.ordered) setNotice('Your order request was sent. Each store will confirm the details with you.') }, [location.state])
  async function perform(fields, success) {
    setBusy(true); setError(''); setNotice('')
    try { await updateOrders(fields); await load(); setEditing(null); setNotice(success); return true } catch (err) { setError(err.message); return false } finally { setBusy(false) }
  }
  const customers = useMemo(() => {
    const grouped = new Map()
    for (const order of data?.orders || []) {
      const current = grouped.get(order.buyer_id) || { name: order.buyer_name, email: order.buyer_email, orders: 0 }
      current.orders++; grouped.set(order.buyer_id, current)
    }
    return [...grouped.values()]
  }, [data])
  const totals = useMemo(() => (data?.orders || []).filter(order => order.status !== 'cancelled').reduce((sum, order) => ({ ...sum, [order.currency]: (sum[order.currency] || 0) + Number(order.subtotal_minor) - Number(order.discount_minor) }), {}), [data])
  const reviewItems = (data?.orders || []).filter(order => order.status === 'delivered').flatMap(order => order.items)
  return <main className="workspace-page section-shell"><div className="workspace-shell"><aside className="workspace-sidebar"><div className="workspace-sidebar-top"><Link className="workspace-brand" to="/">Vora<span>Market</span></Link></div><span className="workspace-sidebar-label">{seller ? 'SELLER WORKSPACE' : 'MY ACCOUNT'}</span><nav aria-label={seller ? 'Seller navigation' : 'Account navigation'}><Link to={seller ? '/seller' : '/register'}><LayoutDashboard size={18}/> Overview</Link>{seller && <Link to="/seller#vendor-products"><Box size={18}/> Products</Link>}{links.map(({ to, label, icon: Icon }) => <Link className={to.endsWith('/' + section) ? 'active' : ''} key={to} to={to}><Icon size={18}/>{label}</Link>)}</nav><div className="workspace-sidebar-account"><Store size={18}/><span><strong>{account?.name || 'Your account'}</strong><small>{seller ? 'Seller' : 'Buyer'}</small></span></div></aside>
    <div className="workspace-main"><div className="workspace-top"><span>{seller ? 'SELLER WORKSPACE' : 'MY ACCOUNT'}</span><Link to={seller ? '/seller' : '/marketplace'}>{seller ? 'Back to overview' : 'Continue shopping'}</Link></div><div className="workspace-title"><div><h1>{titleMap[section]}<span>.</span></h1><p>{descriptions[section]}</p></div></div>
      <nav className="commerce-tabs" aria-label="Workspace sections">{links.map(({ to, label }) => <Link key={to} className={to.endsWith('/' + section) ? 'active' : ''} to={to}>{label}</Link>)}</nav>
      {error && <p className="commerce-alert" role="alert">{error}</p>}{notice && <p className="commerce-success" role="status">{notice}</p>}{loading && <p>Loading…</p>}{!loading && !account && <div className="workspace-panel"><h2>Sign in to continue</h2><Link className="button button-dark" to="/signin">Sign in</Link></div>}
      {data && section === 'orders' && <div className="commerce-order-list">{data.orders.length ? data.orders.map(order => <OrderCard key={order.id} order={order} seller={seller} onUpdate={perform} busy={busy}/>) : <div className="commerce-empty"><Package size={28}/><h2>No orders yet</h2><p>{seller ? 'New orders for your store will appear here.' : 'Your orders will appear here.'}</p>{!seller && <Link className="workspace-outline" to="/marketplace">Explore the marketplace</Link>}</div>}</div>}
      {data && section === 'addresses' && <div className="commerce-stack"><section className="workspace-panel"><div className="workspace-panel-title"><h2>Saved addresses</h2><button className="commerce-link-button" onClick={() => setEditing({})}>+ Add address</button></div>{data.addresses.length ? <div className="commerce-saved-addresses">{data.addresses.map(address => <article key={address.id}><MapPin size={19}/><div><strong>{address.recipient}</strong><p>{address.address_line}, {address.city}, {address.region}, {address.country}<br/>{address.phone}</p><div className="commerce-inline-actions"><button onClick={() => setEditing(address)}>Edit</button><button disabled={busy} onClick={() => perform({ action: 'delete_address', id: address.id }, 'Address removed.')}>Remove</button></div></div></article>)}</div> : <p>No saved addresses yet.</p>}</section>{editing && <section className="workspace-panel"><h2>{editing.id ? 'Edit address' : 'Add an address'}</h2><AddressForm key={editing.id || 'new'} address={editing} busy={busy} onSave={fields => perform({ action: 'save_address', ...fields }, 'Address saved.')} onCancel={() => setEditing(null)}/></section>}</div>}
      {data && section === 'reviews' && <div className="commerce-stack">{reviewItems.length ? reviewItems.map(item => <ReviewForm key={item.id} item={item} onUpdate={perform} busy={busy}/>) : <div className="commerce-empty"><Star size={28}/><h2>No products to review yet</h2><p>Once an order is marked delivered, you can review its products here.</p></div>}</div>}
      {data && section === 'customers' && <section className="workspace-panel"><h2>Customers</h2><p>Based on the most recent 200 orders.</p>{customers.length ? <div className="commerce-table-wrap"><table className="commerce-table"><thead><tr><th>Name</th><th>Email</th><th>Orders</th></tr></thead><tbody>{customers.map(customer => <tr key={customer.email}><td>{customer.name}</td><td>{customer.email}</td><td>{customer.orders}</td></tr>)}</tbody></table></div> : <p>Customers will appear after your first order.</p>}</section>}
      {data && section === 'marketing' && <div className="commerce-stack"><section className="workspace-panel"><h2>Create a discount</h2><p>Customers can enter your code at checkout. The percentage applies to your store’s items.</p><form className="commerce-fields" onSubmit={event => { event.preventDefault(); const form = event.currentTarget; perform({ action: 'save_discount', ...Object.fromEntries(new FormData(form)) }, 'Discount created.').then(saved => { if (saved) form.reset() }) }}><label>Code<input name="code" minLength="3" maxLength="32" placeholder="WELCOME10" required/></label><label>Percentage off<input name="percent_off" type="number" min="1" max="100" required/></label><div className="commerce-form-actions"><button className="button button-dark" disabled={busy}>Create discount</button></div></form></section><section className="workspace-panel"><h2>Your discount codes</h2>{data.discounts.length ? <div className="commerce-table-wrap"><table className="commerce-table"><thead><tr><th>Code</th><th>Discount</th><th>Status</th><th></th></tr></thead><tbody>{data.discounts.map(discount => <tr key={discount.id}><td><strong>{discount.code}</strong></td><td>{discount.percent_off}%</td><td>{Number(discount.active) ? 'Active' : 'Inactive'}</td><td><button className="commerce-link-button" disabled={busy} onClick={() => perform({ action: 'toggle_discount', id: discount.id }, 'Discount updated.')}>{Number(discount.active) ? 'Deactivate' : 'Activate'}</button></td></tr>)}</tbody></table></div> : <p>No discount codes yet.</p>}</section></div>}
      {data && section === 'disputes' && <div className="commerce-stack">{!seller && <section className="workspace-panel"><h2>Ask for help with an order</h2><p>Send a request to the store about a return, refund or another issue. This does not automatically transfer or refund money.</p>{data.orders.length ? <form className="commerce-review-form commerce-dispute-form" onSubmit={event => { event.preventDefault(); const form = event.currentTarget; perform({ action: 'open_dispute', ...Object.fromEntries(new FormData(form)) }, 'Your support request was sent.') }}><label>Order<select name="order_id" defaultValue={location.state?.orderId || ''} required><option value="">Select an order</option>{data.orders.map(order => <option value={order.id} key={order.id}>#{order.id} · {order.store_name}</option>)}</select></label><label>How can the store help?<textarea name="reason" rows="4" maxLength="2000" required/></label><div><button className="button button-dark" disabled={busy}>Send request</button></div></form> : <p>Your orders will appear here when you place a request.</p>}</section>}{data.disputes.length ? data.disputes.map(dispute => <section className="workspace-panel commerce-dispute" key={dispute.id}><div className="commerce-order-top"><div><span className="commerce-overline">ORDER #{dispute.order_id}</span><h2>{seller ? dispute.buyer_name : dispute.store_name}</h2></div><span className="commerce-status">{dispute.status}</span></div><p><strong>Request:</strong> {dispute.reason}</p>{dispute.response && <p><strong>Response:</strong> {dispute.response}</p>}{seller && <form className="commerce-review-form commerce-dispute-form" onSubmit={event => { event.preventDefault(); const form = event.currentTarget; perform({ action: 'respond_dispute', id: dispute.id, ...Object.fromEntries(new FormData(form)) }, 'Response saved.') }}><label>Your response<textarea name="response" rows="3" maxLength="2000" defaultValue={dispute.response || ''} required/></label><label>Status<select name="status" defaultValue={dispute.status}><option value="open">Open</option><option value="closed">Closed</option></select></label><div><button className="button button-dark" disabled={busy}>Save response</button></div></form>}</section>) : <div className="commerce-empty"><ReceiptText size={28}/><h2>No support requests yet</h2><p>Requests about orders will appear here.</p></div>}</div>}
      {data && section === 'analytics' && <><div className="workspace-metrics"><div className="workspace-metric"><ReceiptText size={22}/><strong>{data.orders.length}</strong><span>Orders</span></div><div className="workspace-metric"><Users size={22}/><strong>{customers.length}</strong><span>Customers</span></div><div className="workspace-metric"><Package size={22}/><strong>{data.orders.filter(order => order.status === 'delivered').length}</strong><span>Delivered orders</span></div></div><section className="workspace-panel"><h2>Order item value</h2><p>Excludes cancelled orders. These figures are not confirmed payments and do not include delivery charges.</p>{Object.keys(totals).length ? Object.entries(totals).map(([currency, total]) => <p key={currency}><strong>{formatPrice(total, currency)}</strong> · {currency}</p>) : <p>No order activity yet.</p>}<p>Based on the most recent 200 orders.</p></section></>}
    </div></div></main>
}
