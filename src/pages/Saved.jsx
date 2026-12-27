import { ArrowLeft, Heart } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import ProductCard from '../components/ProductCard'
import { useSaved } from '../contexts/SavedContext'
import { getCatalog } from '../services/api'

export default function Saved() {
  const { slugs, remove } = useSaved()
  const [state, setState] = useState({ products: [], unavailable: [], loading: false, error: false })
  const [retry, setRetry] = useState(0)

  useEffect(() => {
    if (!slugs.length) {
      setState({ products: [], unavailable: [], loading: false, error: false })
      return
    }
    const controller = new AbortController()
    setState(current => ({ ...current, loading: true, error: false }))
    Promise.all(slugs.map(async slug => {
      try { return { slug, product: (await getCatalog({ type: 'product', slug }, controller.signal)).product } }
      catch (error) { return { slug, error } }
    })).then(results => {
      if (controller.signal.aborted) return
      setState({
        products: results.filter(result => result.product).map(result => result.product),
        unavailable: results.filter(result => result.error?.status === 404).map(result => result.slug),
        error: results.some(result => result.error && result.error.status !== 404),
        loading: false,
      })
    })
    return () => controller.abort()
  }, [slugs, retry])

  return <main className="market-page section-shell">
    <Link className="market-back" to="/marketplace"><ArrowLeft size={16}/> Continue shopping</Link>
    <div className="market-page-intro"><span className="market-eyebrow">YOUR FINDS</span><h1>Saved products<span>.</span></h1><p>Your saved products stay on this browser.</p></div>
    {!slugs.length ? <div className="market-empty"><Heart size={32}/><h2>Nothing saved yet</h2><p>Tap the heart on a product to keep it here for later.</p><Link className="market-outline-button" to="/marketplace">Explore products</Link></div> : <>
      {state.loading && <p className="market-state" role="status">Loading saved products…</p>}
      {!state.loading && state.error && <div className="market-empty" role="alert"><h2>Some products couldn’t be loaded</h2><p>Please try again to see your saved products.</p><button className="market-outline-button" onClick={() => setRetry(value => value + 1)}>Try again</button></div>}
      {!state.loading && state.products.length > 0 && <div className="market-product-grid">{state.products.map(product => <ProductCard key={product.id} product={product}/>)}</div>}
      {!state.loading && state.unavailable.map(slug => <div className="saved-unavailable" key={slug}><span>This saved product is no longer available.</span><button onClick={() => remove(slug)}>Remove</button></div>)}
    </>}
  </main>
}
