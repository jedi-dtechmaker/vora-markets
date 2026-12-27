import { ArrowUpRight, Globe2 } from 'lucide-react'
import { Link } from 'react-router-dom'
import WaitlistForm from './WaitlistForm'
import { useSite } from '../contexts/SiteContext'

export default function Hero() {
  const { waitlistEnabled, adminAccess } = useSite()
  const waitlistOnly = waitlistEnabled && !adminAccess
  return <section id="home" className="hero section-shell"><div className="hero-copy"><div className="status"><span/> BUILT FOR AFRICA</div><h1>Commerce is<br/> changing.<br/><em>Be ready.</em></h1><p className="hero-description">A smarter, simpler marketplace for businesses and shoppers across Africa.</p><div className="hero-actions">{waitlistOnly ? <><a className="button button-dark" href="#waitlist">Join Waitlist <ArrowUpRight size={16} aria-hidden="true"/></a><a href="#about" className="hero-seller-link">Discover VoraMarket <ArrowUpRight size={16} aria-hidden="true"/></a></> : <><Link className="button button-dark" to="/register">Get started <ArrowUpRight size={16} aria-hidden="true"/></Link><Link to="/marketplace" className="hero-seller-link">Explore market <ArrowUpRight size={16} aria-hidden="true"/></Link></>}</div>{waitlistEnabled && <div className="hero-waitlist"><WaitlistForm id="hero-email"/></div>}<div className="africa-label"><Globe2 size={20}/> <span>Built for Africa</span></div></div><div className="hero-art"><img src="/images/hero-shopping-bag.png" alt="Vora Market shopping bag with green and yellow brand accents"/></div></section>
}
