import { ArrowRight, Search, Sparkles } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import CatalogGrid from '../components/CatalogGrid'
import useProducts from '../hooks/useProducts'

export default function Marketplace() {
  const [input, setInput] = useState('')
  const [search, setSearch] = useState('')
  const [category, setCategory] = useState('')
  const catalog = useProducts({ search, category })
  const filters = <><button type="button" className={!category ? 'active' : ''} aria-pressed={!category} onClick={() => setCategory('')}>All products</button>{catalog.categories.map(item => <button type="button" key={item} className={category === item ? 'active' : ''} aria-pressed={category === item} onClick={() => setCategory(item)}>{item}</button>)}</>
  return <main className="market-page section-shell">
    <section className="market-hero"><div className="market-hero-copy"><span className="market-hero-eyebrow"><Sparkles size={15}/> THE VORAMARKET EXPERIENCE</span><h1>Shop. Sell. Grow.</h1><p>Discover products from independent businesses, all in one place.</p><a className="market-yellow-button" href="#browse">Explore products <ArrowRight size={17}/></a></div><div className="market-hero-art" aria-hidden="true"><img className="market-hero-bag" src="/images/hero-shopping-bag.png" alt=""/></div></section>
    <section id="browse" className="market-browse"><div className="market-heading"><div><span className="market-eyebrow">DISCOVER SOMETHING NEW</span><h2>Explore the marketplace</h2><p>Find something you love from businesses on VoraMarket.</p></div><Link className="market-text-link" to="/stores">Explore stores <ArrowRight size={16}/></Link></div>
      <form className="market-search" onSubmit={event => { event.preventDefault(); setSearch(input.trim()) }}><Search size={20}/><label className="sr-only" htmlFor="market-search">Search products, categories, or stores</label><input id="market-search" value={input} onChange={event => setInput(event.target.value)} placeholder="Search products, categories, or stores"/><button type="submit">Search</button></form>
      <div className={`market-browse-layout ${catalog.categories.length ? '' : 'no-filters'}`}>{catalog.categories.length > 0 && <aside className="market-filter-sidebar" aria-label="Product categories"><h3>Categories</h3>{filters}</aside>}<div className="market-browse-results">{catalog.categories.length > 0 && <div className="market-categories market-categories-mobile" aria-label="Product categories">{filters}</div>}<div className="market-list-heading"><h3>{search ? `Results for “${search}”` : category || 'All products'}</h3>{(search || category) && <button onClick={() => { setSearch(''); setInput(''); setCategory('') }}>Clear filters</button>}</div><CatalogGrid catalog={catalog} emptyTitle={search || category ? 'No products found' : 'The marketplace is getting ready'} emptyText={search || category ? 'Try a different search or category.' : 'New products from VoraMarket stores will appear here.'}/></div></div>
    </section>
    <section className="market-seller-banner"><div><span className="market-eyebrow">GROW WITH VORAMARKET</span><h2>Have something to sell?</h2><p>Bring your business closer to customers with your own store and a place in the marketplace.</p></div><Link className="button button-dark" to="/register?role=seller">Seller accounts <ArrowRight size={16}/></Link></section>
  </main>
}
