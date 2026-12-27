import { ArrowLeft, ArrowRight, ArrowUpRight, Heart, Minus, Plus, ShoppingBag, Store } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { ProductImage, formatPrice } from '../components/ProductCard'
import ProductReviews from '../components/ProductReviews'
import { useCart } from '../contexts/CartContext'
import { useSaved } from '../contexts/SavedContext'
import { getCatalog } from '../services/api'

export default function ProductPage() {
  const { slug } = useParams()
  const { add, items } = useCart()
  const { has, toggle } = useSaved()
  const [state, setState] = useState({ loading: true, error: '', product: null })
  const [quantity, setQuantity] = useState(1)
  const [added, setAdded] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    setState({ loading: true, error: '', product: null }); setQuantity(1); setAdded(false)
    getCatalog({ type: 'product', slug }, controller.signal).then(data => setState({ loading: false, error: '', product: data.product })).catch(error => { if (error.name !== 'AbortError') setState({ loading: false, error: error.message, product: null }) })
    return () => controller.abort()
  }, [slug])
  const product = state.product
  const inBag = product ? items.find(item => item.id === product.id)?.quantity || 0 : 0
  const remaining = product ? Math.max(0, product.stock_quantity - inBag) : 0
  return <main className="market-page section-shell"><Link className="market-back" to="/marketplace"><ArrowLeft size={16}/> Back to marketplace</Link>{state.loading ? <p className="market-state" role="status">Loading product…</p> : state.error ? <div className="market-empty" role="alert"><h1>Product unavailable</h1><p>{state.error}</p><Link className="market-outline-button" to="/marketplace">Explore products</Link></div> : <div className="market-detail"><ProductImage product={product} className="market-detail-image"/><div className="market-detail-copy"><span className="market-eyebrow">{product.category}</span><h1>{product.name}</h1><Link className="market-detail-store" to={`/store/${encodeURIComponent(product.store.slug)}`}><Store size={16}/>{product.store.name} <ArrowUpRight size={15} aria-hidden="true"/></Link><strong className="market-detail-price">{formatPrice(product.price_minor, product.currency)}</strong><p className="market-detail-stock">{product.stock_quantity > 0 ? 'In stock' : 'Out of stock'}</p><p className="market-detail-description">{product.description || 'Discover this product from a VoraMarket business.'}</p><div className="market-detail-actions"><div className="market-quantity"><button aria-label="Decrease quantity" onClick={() => setQuantity(value => Math.max(1, value - 1))}><Minus size={16}/></button><span>{quantity}</span><button aria-label="Increase quantity" disabled={quantity >= remaining} onClick={() => setQuantity(value => Math.min(remaining, value + 1))}><Plus size={16}/></button></div><button className="button button-dark" disabled={!remaining} onClick={() => { add(product, Math.min(quantity, remaining)); setAdded(true) }}><ShoppingBag size={17}/>{remaining ? 'Add to bag' : product.stock_quantity ? 'Already in bag' : 'Out of stock'}</button></div><button type="button" className="detail-save" aria-pressed={has(product.slug)} onClick={() => toggle(product.slug)}><Heart size={17} fill={has(product.slug) ? 'currentColor' : 'none'}/>{has(product.slug) ? 'Remove from saved products' : 'Save for later'}</button>{added && <p className="market-added" role="status">Added to your bag. <Link to="/cart">View bag <ArrowRight size={15} aria-hidden="true"/></Link></p>}</div></div>}{product && <ProductReviews productId={product.id}/>}</main>
}
