export default function Brand({ light = false }) {
  return <a className={`brand ${light ? 'brand-light' : ''}`} href="/#home" aria-label="Vora Market home">
    <img className="brand-logo" src="/images/voramarket-logo.png" alt="" width="1200" height="176"/>
  </a>
}
