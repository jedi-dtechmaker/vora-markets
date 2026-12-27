import { PackageSearch } from 'lucide-react'
import ProductCard from './ProductCard'

export default function CatalogGrid({ catalog, emptyTitle = 'No products here yet', emptyText = 'Check back soon to discover more from VoraMarket.' }) {
  if (catalog.loading) return <p className="market-state" role="status">Loading products…</p>
  if (catalog.error && !catalog.products.length) return <div className="market-empty" role="alert"><PackageSearch size={32}/><h3>We couldn’t load products</h3><p>{catalog.error}</p><button className="market-outline-button" onClick={catalog.retry}>Try again</button></div>
  if (!catalog.products.length) return <div className="market-empty"><PackageSearch size={32}/><h3>{emptyTitle}</h3><p>{emptyText}</p></div>
  return <><div className="market-product-grid">{catalog.products.map(product => <ProductCard key={product.id} product={product}/>)}</div>{catalog.error && <p className="market-inline-error" role="alert">{catalog.error}</p>}{catalog.hasMore && <div className="market-load-more"><button className="market-outline-button" disabled={catalog.loadingMore} onClick={catalog.loadMore}>{catalog.loadingMore ? 'Loading…' : 'Show more products'}</button></div>}</>
}
