import { ArrowRight, Store } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getCatalog } from '../services/api'

export default function Stores() {
  const [state, setState] = useState({ loading: true, error: '', stores: [] })
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    setState({ loading: true, error: '', stores: [] })
    getCatalog({ type: 'stores' }, controller.signal).then(data => setState({ loading: false, error: '', stores: data.stores })).catch(error => { if (error.name !== 'AbortError') setState({ loading: false, error: error.message, stores: [] }) })
    return () => controller.abort()
  }, [retry])
  return <main className="market-page section-shell"><div className="market-page-intro"><span className="market-eyebrow">MEET THE BUSINESSES</span><h1>Explore our stores<span>.</span></h1><p>Discover the people and businesses behind the products.</p></div>
    {state.loading ? <p className="market-state" role="status">Loading stores…</p> : state.error ? <div className="market-empty" role="alert"><Store size={32}/><h3>We couldn’t load stores</h3><p>{state.error}</p><button className="market-outline-button" onClick={() => setRetry(value => value + 1)}>Try again</button></div> : state.stores.length ? <div className="market-store-grid">{state.stores.map(store => <Link className="market-store-card" key={store.slug} to={`/store/${encodeURIComponent(store.slug)}`}><span className="market-store-icon"><Store size={25}/></span><h2>{store.name}</h2><p>{store.description || `Discover products from ${store.name}.`}</p><div><span>{store.country} · {store.product_count} {store.product_count === 1 ? 'product' : 'products'}</span><ArrowRight size={18}/></div></Link>)}</div> : <div className="market-empty"><Store size={32}/><h3>No stores to show yet</h3><p>Check back to discover businesses on VoraMarket.</p></div>}
    <div className="market-back-row"><Link className="market-text-link" to="/marketplace">Browse the marketplace <ArrowRight size={16}/></Link></div>
  </main>
}
