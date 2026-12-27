import { Link } from 'react-router-dom'

export default function Brand({ light = false }) {
  return <Link className={`brand ${light ? 'brand-light' : ''}`} to="/" aria-label="Vora Market home">
    <img className="brand-logo" src="/images/voramarket-logo.png" alt="" width="1200" height="176"/>
  </Link>
}
