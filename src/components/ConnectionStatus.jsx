import { useEffect, useState } from 'react'
import { WifiOff } from 'lucide-react'

export default function ConnectionStatus() {
  const [status, setStatus] = useState(() => navigator.onLine ? 'online' : 'offline')

  useEffect(() => {
    let stopped = false
    let controller
    let checking = false

    const check = async () => {
      if (!navigator.onLine) {
        controller?.abort()
        setStatus('offline')
        return
      }
      if (checking) return
      checking = true
      controller = new AbortController()
      let timedOut = false
      const timeout = setTimeout(() => { timedOut = true; controller.abort() }, 5000)
      try {
        await fetch(`/connection-check.txt?t=${Date.now()}`, { cache: 'no-store', signal: controller.signal })
        if (!stopped) setStatus('online')
      } catch (error) {
        if (!stopped && (error.name !== 'AbortError' || timedOut)) setStatus(navigator.onLine ? 'unreachable' : 'offline')
      } finally {
        clearTimeout(timeout)
        checking = false
      }
    }
    const offline = () => { controller?.abort(); setStatus('offline') }
    const online = () => { check() }
    const visibility = () => { if (document.visibilityState === 'visible') check() }
    window.addEventListener('online', online)
    window.addEventListener('offline', offline)
    window.addEventListener('focus', online)
    document.addEventListener('visibilitychange', visibility)
    check()
    const timer = setInterval(check, 5000)
    return () => {
      stopped = true
      controller?.abort()
      clearInterval(timer)
      window.removeEventListener('online', online)
      window.removeEventListener('offline', offline)
      window.removeEventListener('focus', online)
      document.removeEventListener('visibilitychange', visibility)
    }
  }, [])

  return <div className="connection-status" role="status" aria-live="polite" aria-atomic="true">
    {status !== 'online' && <div className="connection-status-banner"><WifiOff size={18} aria-hidden="true"/><span><strong>{status === 'offline' ? 'You’re offline.' : 'Connection lost.'}</strong> Check your internet connection and try again.</span></div>}
  </div>
}
