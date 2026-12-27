import { ArrowLeft, ShoppingBag, Trash2 } from 'lucide-react'
import { Link } from 'react-router-dom'
import { ProductImage, formatPrice } from '../components/ProductCard'
import { useCart } from '../contexts/CartContext'

export default function Cart() {
  const { items, update, remove } = useCart()
  const totals = items.reduce((result, item) => {
    result[item.currency] = (result[item.currency] || 0) + item.price_minor * item.quantity
    return result
  }, {})

  return <main className="market-page section-shell">
    <Link className="market-back" to="/marketplace"><ArrowLeft size={16}/> Continue shopping</Link>
    <div className="market-page-intro"><span className="market-eyebrow">YOUR SELECTION</span><h1>Your shopping bag<span>.</span></h1><p>Products you’ve saved for later.</p></div>
    {!items.length ? <div className="market-empty"><ShoppingBag size={32}/><h2>Your bag is empty</h2><p>Explore the marketplace to find something you love.</p><Link className="market-outline-button" to="/marketplace">Explore products</Link></div> : <div className="market-cart-layout">
      <div className="market-cart-items">{items.map(item => <article className="market-cart-item" key={item.id}>
        <Link to={`/product/${encodeURIComponent(item.slug)}`}><ProductImage product={item}/></Link>
        <div className="market-cart-info"><Link to={`/product/${encodeURIComponent(item.slug)}`} className="market-product-name">{item.name}</Link><Link className="market-product-store" to={`/store/${encodeURIComponent(item.store.slug)}`}>{item.store.name}</Link><strong>{formatPrice(item.price_minor, item.currency)}</strong><div className="market-cart-controls"><label>Qty <input type="number" min="1" max={item.stock_quantity} value={item.quantity} onChange={event => update(item.id, Number(event.target.value))}/></label><button onClick={() => remove(item.id)} aria-label={`Remove ${item.name} from bag`}><Trash2 size={16}/> Remove</button></div></div>
      </article>)}</div>
      <aside className="market-cart-summary">
        <h2>Order summary</h2>
        {Object.entries(totals).map(([currency, total]) => <div className="market-summary-row" key={currency}><span>Subtotal ({currency})</span><strong>{formatPrice(total, currency)}</strong></div>)}
        <p>Prices and availability are confirmed at checkout. Delivery charges are arranged separately with each seller.</p>
        <p>Your available payment method appears at checkout.</p>
        <Link className="button button-dark" to="/checkout">Continue to checkout</Link>
      </aside>
    </div>}
  </main>
}
