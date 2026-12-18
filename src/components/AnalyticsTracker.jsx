import { useEffect } from 'react'
import { useLocation } from 'react-router-dom'

export default function AnalyticsTracker() {
  const location = useLocation()
  useEffect(() => {
    const payload = JSON.stringify({ path: `${location.pathname}${location.search}`, referrer: document.referrer })
    if (navigator.sendBeacon) {
      navigator.sendBeacon('/api/track', new Blob([payload], { type: 'application/json' }))
    } else {
      fetch('/api/track', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: payload, keepalive: true }).catch(() => {})
    }
  }, [location.pathname, location.search])
  return null
}
