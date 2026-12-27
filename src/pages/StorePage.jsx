import { ArrowLeft, Heart, MapPin, Package, Search, ShoppingBag, Store, UserRound } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import CatalogGrid from '../components/CatalogGrid'
import { storeTheme } from '../components/StoreThemeControls'
import { useCart } from '../contexts/CartContext'
import { useSaved } from '../contexts/SavedContext'
import useProducts from '../hooks/useProducts'
import { getCatalog } from '../services/api'

export default function StorePage({ account }) {
  const { slug } = useParams()
  const [state, setState] = useState({ loading: true, error: '', store: null })
  const [input, setInput] = useState('')
  const [search, setSearch] = useState('')
  const [category, setCategory] = useState('')
  const { count } = useCart()
  const { count: savedCount } = useSaved()
  const catalog = useProducts({ store: slug, search, category })
  useEffect(() => {
    const controller = new AbortController()
    setInput(''); setSearch(''); setCategory('')
    setState({ loading: true, error: '', store: null })
    getCatalog({ type: 'store', slug }, controller.signal).then(data => setState({ loading: false, error: '', store: data.store })).catch(error => { if (error.name !== 'AbortError') setState({ loading: false, error: error.message, store: null }) })
    return () => controller.abort()
  }, [slug])
  const appearance = state.store?.appearance || {}
  const phone = (appearance.whatsapp || '').replace(/\D/g, '')
  const theme = storeTheme(appearance)
  const contactLink = phone ? `https://wa.me/${phone}` : appearance.contactEmail ? `mailto:${appearance.contactEmail}` : ''
  function submitSearch(event) {
    event.preventDefault(); setSearch(input.trim()); setCategory('')
    document.getElementById('store-products')?.scrollIntoView({ behavior: 'smooth' })
  }
  return <main className="market-page section-shell store-page"><Link className="market-back" to="/stores"><ArrowLeft size={16}/> All stores</Link>{state.loading ? <p className="market-state" role="status">Loading store…</p> : state.error ? <div className="market-empty" role="alert"><Store size={32}/><h1>Store unavailable</h1><p>{state.error}</p><Link className="market-outline-button" to="/stores">Explore stores</Link></div> : <div id="store-top" className="store-custom-theme" style={{ ...theme, '--store-hero-ink': appearance.bannerUrl ? '#ffffff' : theme['--store-primary-ink'] }}>
    <header className="store-header"><a className="store-brand" href="#store-top"><span className="store-brand-mark" aria-hidden="true">{state.store.name.trim().charAt(0).toUpperCase()}</span><span><strong>{state.store.name}</strong><small>Independent store on VoraMarket</small></span></a><form className="store-search" onSubmit={submitSearch}><label className="sr-only" htmlFor="store-search">Search this store</label><input id="store-search" value={input} onChange={event => setInput(event.target.value)} placeholder="Search this store"/><button type="submit" aria-label="Search this store"><Search size={19}/></button></form><div className="store-header-actions"><Link to="/register" aria-label="Your account"><UserRound size={19}/></Link><Link to="/saved" aria-label={`Saved products, ${savedCount} items`}><Heart size={19}/></Link>{account === null && <Link to="/cart" aria-label={`Shopping bag, ${count} items`}><ShoppingBag size={19}/>{count > 0 && <span>{count > 99 ? '99+' : count}</span>}</Link>}</div></header>
    <nav className="store-section-nav" aria-label="Store sections"><a href="#store-top">Home</a><a href="#store-products">Shop</a>{contactLink && <a href={contactLink} target={phone ? '_blank' : undefined} rel={phone ? 'noreferrer' : undefined}>Contact</a>}</nav>
    <section className={`market-store-hero ${appearance.look ? `store-look-${appearance.look}` : ''}`} style={appearance.bannerUrl ? { backgroundImage: `linear-gradient(90deg, rgba(5,35,28,.85), rgba(5,35,28,.35)), url(${JSON.stringify(appearance.bannerUrl)})`, backgroundSize: 'cover', backgroundPosition: 'center', color: 'white' } : undefined}><span className="market-store-hero-icon"><Store size={34}/></span><div><span className="market-eyebrow">Welcome to {state.store.name}</span><h1>{appearance.headline || state.store.name}</h1><p>{appearance.tagline || state.store.description || `Welcome to ${state.store.name}.`}</p><span className="market-store-location"><MapPin size={15}/>{state.store.country}</span><p><a className="market-outline-button" href="#store-products">{appearance.buttonText || 'Shop now'}</a></p>{(phone || appearance.contactEmail) && <div className="store-contacts">{phone && <a href={`https://wa.me/${phone}`} target="_blank" rel="noreferrer">Contact on WhatsApp</a>}{appearance.contactEmail && <a href={`mailto:${appearance.contactEmail}`}>Email store</a>}</div>}</div></section>
    <div className="store-highlights"><span><Store size={20}/><span><strong>Independent store</strong><small>On VoraMarket</small></span></span><span><MapPin size={20}/><span><strong>{state.store.country}</strong><small>Store location</small></span></span><span><Package size={20}/><span><strong>{state.store.product_count} {Number(state.store.product_count) === 1 ? 'product' : 'products'}</strong><small>Available to explore</small></span></span></div>
    <section id="store-products" className="market-browse"><div className="market-list-heading"><h2>{search ? `Results for “${search}”` : 'Shop this store'}</h2>{(search || category) && <button type="button" onClick={() => { setInput(''); setSearch(''); setCategory('') }}>Clear filters</button>}</div>{catalog.categories.length > 0 && <div className="store-categories" aria-label="Store categories"><button type="button" className={!category ? 'active' : ''} aria-pressed={!category} onClick={() => setCategory('')}>All products</button>{catalog.categories.map(item => <button type="button" key={item} className={category === item ? 'active' : ''} aria-pressed={category === item} onClick={() => setCategory(item)}>{item}</button>)}</div>}<CatalogGrid catalog={catalog} emptyTitle={search || category ? 'No products found' : 'No products in this store yet'} emptyText={search || category ? 'Try another search or category.' : undefined}/></section>
  </div>}</main>
}
