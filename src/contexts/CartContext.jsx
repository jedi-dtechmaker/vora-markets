import { createContext, useContext, useEffect, useMemo, useState } from 'react'

const CartContext = createContext(null)
const storageKey = 'voramarket-cart-v1'

function initialCart() {
  try {
    const saved = JSON.parse(localStorage.getItem(storageKey) || '[]')
    return Array.isArray(saved) ? saved.filter(item => item && Number.isInteger(item.id) && Number.isInteger(item.quantity) && item.quantity > 0 && Number.isInteger(item.stock_quantity) && item.stock_quantity >= item.quantity && Number.isInteger(item.price_minor) && typeof item.name === 'string' && typeof item.slug === 'string' && typeof item.currency === 'string' && item.store && typeof item.store.slug === 'string') : []
  } catch { return [] }
}

export function CartProvider({ children }) {
  const [items, setItems] = useState(initialCart)
  useEffect(() => {
    try { localStorage.setItem(storageKey, JSON.stringify(items)) } catch { /* Cart still works for this session. */ }
  }, [items])

  const value = useMemo(() => ({
    items,
    count: items.reduce((sum, item) => sum + item.quantity, 0),
    add(product, amount = 1) {
      if (!product || product.stock_quantity < 1) return
      setItems(current => {
        const existing = current.find(item => item.id === product.id)
        const quantity = Math.min(product.stock_quantity, (existing?.quantity || 0) + amount)
        const next = { ...product, quantity }
        return existing ? current.map(item => item.id === product.id ? next : item) : [...current, next]
      })
    },
    update(id, amount) {
      if (!Number.isInteger(amount) || amount < 1) return
      setItems(current => current.map(item => item.id === id
        ? { ...item, quantity: Math.max(1, Math.min(item.stock_quantity, amount)) }
        : item))
    },
    remove(id) { setItems(current => current.filter(item => item.id !== id)) },
    clear() { setItems([]) },
  }), [items])
  return <CartContext.Provider value={value}>{children}</CartContext.Provider>
}

export function useCart() { return useContext(CartContext) }
