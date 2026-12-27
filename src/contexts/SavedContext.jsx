import { createContext, useContext, useEffect, useMemo, useState } from 'react'

const SavedContext = createContext(null)
const storageKey = 'voramarket-saved-v1'

function readSaved() {
  try {
    const saved = JSON.parse(localStorage.getItem(storageKey) || '[]')
    return Array.isArray(saved) ? [...new Set(saved.filter(slug => typeof slug === 'string' && slug.length > 0 && slug.length <= 190))] : []
  } catch { return [] }
}

export function SavedProvider({ children }) {
  const [slugs, setSlugs] = useState(readSaved)
  useEffect(() => {
    try { localStorage.setItem(storageKey, JSON.stringify(slugs)) } catch { /* Saved products still work in this session. */ }
  }, [slugs])

  const value = useMemo(() => ({
    slugs,
    count: slugs.length,
    has: slug => slugs.includes(slug),
    toggle(slug) {
      if (typeof slug !== 'string' || !slug || slug.length > 190) return
      setSlugs(current => current.includes(slug) ? current.filter(item => item !== slug) : [...current, slug])
    },
    remove(slug) { setSlugs(current => current.filter(item => item !== slug)) },
  }), [slugs])
  return <SavedContext.Provider value={value}>{children}</SavedContext.Provider>
}

export function useSaved() { return useContext(SavedContext) }
