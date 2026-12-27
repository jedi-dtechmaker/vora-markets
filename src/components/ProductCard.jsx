import { ArrowUpRight, Heart, Package, Plus } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { useCart } from '../contexts/CartContext'
import { useSaved } from '../contexts/SavedContext'

export function formatPrice(minor, currency) {
  try { return new Intl.NumberFormat('en', { style: 'currency', currency }).format(minor / 100) }
  catch { return `${currency} ${(minor / 100).toFixed(2)}` }
}

export function ProductImage({ product, className = '' }) {
  const [broken, setBroken] = useState(false)
  useEffect(() => setBroken(false), [product.image_url])
  return <div className={`market-product-image ${className}`}>{product.image_url && !broken ? <img src={product.image_url} alt={product.name} loading="lazy" onError={() => setBroken(true)}/> : <Package size={40} strokeWidth={1.2} aria-hidden="true"/>}</div>
}

export default function ProductCard({ product }) {
  const { add } = useCart()
  const { has, toggle } = useSaved()
  const saved = has(product.slug)
  return <article className="market-product-card">
    <div className="market-image-wrap"><Link to={`/product/${encodeURIComponent(product.slug)}`} className="market-image-link" aria-label={`View ${product.name}`}><ProductImage product={product}/><span className="market-image-arrow"><ArrowUpRight size={16}/></span></Link><button type="button" className={`market-save ${saved ? 'is-saved' : ''}`} aria-pressed={saved} aria-label={`${saved ? 'Remove' : 'Save'} ${product.name}${saved ? ' from saved products' : ''}`} onClick={() => toggle(product.slug)}><Heart size={17} fill={saved ? 'currentColor' : 'none'}/></button></div>
    <div className="market-product-info"><span className="market-product-category">{product.category}</span><Link to={`/product/${encodeURIComponent(product.slug)}`} className="market-product-name">{product.name}</Link><Link to={`/store/${encodeURIComponent(product.store.slug)}`} className="market-product-store">{product.store.name}</Link><div className="market-product-bottom"><strong>{formatPrice(product.price_minor, product.currency)}</strong><button type="button" className="market-add market-add-labeled" onClick={() => add(product)} disabled={product.stock_quantity < 1} aria-label={product.stock_quantity < 1 ? `${product.name} is out of stock` : `Add ${product.name} to bag`}><Plus size={17}/><span>{product.stock_quantity < 1 ? 'Out of stock' : 'Add to bag'}</span></button></div>{product.stock_quantity < 1 && <span className="market-stock-out">Out of stock</span>}</div>
  </article>
}
