import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { ArrowRight, Check, LockKeyhole, Mail, X } from 'lucide-react'
import { joinWaitlist } from '../services/api'

const categories = ['Business owner', 'Online seller', 'Supplier or vendor', 'Shopper', 'Developer', 'Other']
const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

export default function WaitlistForm({ id }) {
  const [email, setEmail] = useState('')
  const [open, setOpen] = useState(false)
  const [status, setStatus] = useState('idle')
  const [message, setMessage] = useState('')
  const dialog = useRef(null)
  const statusRef = useRef(status)
  statusRef.current = status

  useEffect(() => {
    if (!open) return

    const previousFocus = document.activeElement
    const scrollY = window.scrollY
    const body = document.body
    const previousStyles = {
      position: body.style.position,
      top: body.style.top,
      left: body.style.left,
      right: body.style.right,
      width: body.style.width,
      overflow: body.style.overflow,
    }
    Object.assign(body.style, { position: 'fixed', top: `-${scrollY}px`, left: '0', right: '0', width: '100%', overflow: 'hidden' })
    dialog.current?.focus({ preventScroll: true })

    const onKeyDown = event => {
      if (event.key === 'Escape' && statusRef.current !== 'loading') {
        event.preventDefault()
        setOpen(false)
      }
      if (event.key !== 'Tab' || !dialog.current) return
      const focusable = [...dialog.current.querySelectorAll(focusableSelector)].filter(element => element.getClientRects().length > 0)
      if (!focusable.length) {
        event.preventDefault()
        dialog.current.focus()
        return
      }
      const first = focusable[0]
      const last = focusable[focusable.length - 1]
      if (event.shiftKey && (document.activeElement === first || !dialog.current.contains(document.activeElement) || document.activeElement === dialog.current)) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && (document.activeElement === last || !dialog.current.contains(document.activeElement))) {
        event.preventDefault()
        first.focus()
      }
    }
    window.addEventListener('keydown', onKeyDown)
    return () => {
      window.removeEventListener('keydown', onKeyDown)
      Object.assign(body.style, previousStyles)
      window.scrollTo({ top: scrollY, left: 0, behavior: 'instant' })
      previousFocus?.focus({ preventScroll: true })
    }
  }, [open])

  const submitDetails = async event => {
    event.preventDefault()
    if (status === 'loading') return
    const data = Object.fromEntries(new FormData(event.currentTarget))
    setStatus('loading')
    setMessage('')
    try {
      await joinWaitlist({ ...data, email })
      setStatus('success')
    } catch (error) {
      setStatus('error')
      setMessage(error.message || 'Something went wrong. Please try again.')
    }
  }

  return <div className="waitlist-area">
    <form className="email-form" onSubmit={event => { event.preventDefault(); setStatus('idle'); setMessage(''); setOpen(true) }}>
      <label className="sr-only" htmlFor={id}>Email address</label>
      <Mail size={20} aria-hidden="true"/>
      <input id={id} type="email" placeholder="Enter your email address" value={email} onChange={event => setEmail(event.target.value)} required/>
      <button className="button button-dark" type="submit">Join Waitlist <ArrowRight size={17}/></button>
    </form>
    <p className="privacy-note"><LockKeyhole size={14}/> Your information is safe with us.</p>
    {open && createPortal(
      <div className="modal-backdrop" onMouseDown={event => { if (event.target === event.currentTarget && status !== 'loading') setOpen(false) }}>
        <div className="signup-dialog" role="dialog" aria-modal="true" aria-labelledby={`${id}-title`} tabIndex="-1" ref={dialog}>
          <button type="button" className="close-dialog" aria-label="Close signup" onClick={() => setOpen(false)} disabled={status === 'loading'}><X size={20}/></button>
          {status === 'success' ? <div className="success-message">
            <span className="success-icon"><Check size={24} aria-hidden="true"/></span><h2 id={`${id}-title`}>You’re on the list.</h2>
            <p>Thanks for joining us. We’ll be in touch when there’s news to share.</p>
            <button className="button button-dark" onClick={() => setOpen(false)}>Done</button>
          </div> : <>
            <span className="eyebrow">EARLY ACCESS</span><h2 id={`${id}-title`}>Let’s get to know you.</h2>
            <p>Tell us a little about yourself to join the Vora Market waitlist.</p>
            <form className="details-form" onSubmit={submitDetails}>
              <label>Full name<input name="full_name" autoComplete="name" required placeholder="Your full name"/></label>
              <label>Email address<input value={email} type="email" disabled/></label>
              <label>I’m joining as<select name="category" required defaultValue=""><option value="" disabled>Select a category</option>{categories.map(category => <option key={category}>{category}</option>)}</select></label>
              <label>Country<input name="country" autoComplete="country-name" required placeholder="Your country"/></label>
              <label>Business name <span>(optional)</span><input name="business_name" autoComplete="organization" placeholder="Your business name"/></label>
              {message && <p className="form-error" role="alert">{message}</p>}
              <button className="button button-dark submit-details" disabled={status === 'loading'} type="submit">{status === 'loading' ? 'Joining...' : 'Join the waitlist'} <ArrowRight size={17}/></button>
            </form>
          </>}
        </div>
      </div>, document.body
    )}
  </div>
}
