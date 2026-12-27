export default function BrandLoader({ compact = false }) {
  return <div className={`brand-loader${compact ? ' brand-loader-compact' : ''}`} role="status" aria-label="Loading"><span className="brand-loader-ring"><img src="/favicon-192.png" alt="" width="72" height="72"/></span><span className="brand-loader-label">Loading Vora Market</span></div>
}
