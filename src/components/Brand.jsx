export function BrandMark({ className = '' }) {
  return <svg className={className} viewBox="0 0 48 38" fill="none" aria-hidden="true"><path d="M1 2h12l11 21L35 2h12L25 37h-8L1 2Z" fill="#087A4A"/><path d="M24 23 35 2h8L25 34l-4-7 3-4Z" fill="#FACC15"/><path d="M1 2h8l16 32-1 3h-7L1 2Z" fill="#064E3B"/></svg>
}
export default function Brand({ light = false }) { return <a className={`brand ${light ? 'brand-light' : ''}`} href="/#home" aria-label="Vora Market home"><BrandMark className="brand-mark"/><span>Vora<span>Market</span></span></a> }
