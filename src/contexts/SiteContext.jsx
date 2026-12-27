import { createContext, useContext, useEffect, useState } from 'react'
import { useLocation } from 'react-router-dom'
import { getSiteSettings } from '../services/api'

const SiteContext = createContext({ waitlistEnabled: false, adminAccess: false, loading: true, error: false })

export function SiteProvider({ children }) {
  const { pathname } = useLocation()
  const [settings, setSettings] = useState({ path: null, status: 'loading', waitlistEnabled: false, adminAccess: false })
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    let active = true
    let controller
    const refresh = () => {
      controller?.abort()
      controller = new AbortController()
      getSiteSettings(controller.signal)
        .then(result => {
          if (typeof result.waitlist_enabled !== 'boolean') throw new Error('Site settings unavailable')
          if (active) setSettings({ path: pathname, status: 'ready', waitlistEnabled: result.waitlist_enabled, adminAccess: result.admin_access === true })
        })
        .catch(error => {
          if (active && error.name !== 'AbortError') setSettings({ path: pathname, status: 'error', waitlistEnabled: false, adminAccess: false })
        })
    }
    const visibility = () => { if (document.visibilityState === 'visible') refresh() }
    refresh()
    window.addEventListener('focus', refresh)
    document.addEventListener('visibilitychange', visibility)
    const timer = window.setInterval(visibility, 30000)
    return () => {
      active = false
      controller?.abort()
      window.clearInterval(timer)
      window.removeEventListener('focus', refresh)
      document.removeEventListener('visibilitychange', visibility)
    }
  }, [pathname, attempt])

  return <SiteContext.Provider value={{
    waitlistEnabled: settings.waitlistEnabled,
    adminAccess: settings.adminAccess,
    loading: settings.path !== pathname || settings.status === 'loading',
    error: settings.path === pathname && settings.status === 'error',
    retrySettings: () => setAttempt(value => value + 1),
  }}>{children}</SiteContext.Provider>
}

export function useSite() { return useContext(SiteContext) }
