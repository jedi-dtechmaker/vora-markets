import { useEffect, useState } from 'react'
import { ArrowRight, Menu, X } from 'lucide-react'
import Brand from './Brand'
const links = [['Home', '#home'], ['About', '#about'], ['Features', '#features'], ['FAQ', '#faq']]
export default function Navbar() {
 const [open, setOpen] = useState(false); const [scrolled, setScrolled] = useState(false)
 useEffect(() => { const onScroll = () => setScrolled(window.scrollY > 10); onScroll(); window.addEventListener('scroll', onScroll); return () => window.removeEventListener('scroll', onScroll) }, [])
 return <header className={`site-header ${scrolled ? 'is-scrolled' : ''}`}><div className="nav-wrap"><Brand/><nav className="desktop-nav" aria-label="Main navigation">{links.map(([label, href]) => <a key={label} href={`/${href}`}>{label}</a>)}</nav><a className="button button-dark nav-cta" href="/#waitlist">Join Waitlist <ArrowRight size={16}/></a><button className="menu-toggle" onClick={() => setOpen(!open)} aria-label={open ? 'Close menu' : 'Open menu'} aria-expanded={open} aria-controls="mobile-nav">{open ? <X/> : <Menu/>}</button></div><nav id="mobile-nav" className={`mobile-nav ${open ? 'open' : ''}`} aria-label="Mobile navigation">{links.map(([label, href]) => <a key={label} href={`/${href}`} onClick={() => setOpen(false)}>{label}</a>)}<a href="/#waitlist" onClick={() => setOpen(false)}>Join Waitlist <ArrowRight size={16}/></a></nav></header>
}
