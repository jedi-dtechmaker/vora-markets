import { useEffect, useRef, useState } from 'react'
import { getCatalog } from '../services/api'

export default function useProducts({ search = '', category = '', store = '' } = {}) {
  const [state, setState] = useState({ products: [], categories: [], hasMore: false, loading: true, error: '', loadingMore: false })
  const [retry, setRetry] = useState(0)
  const generation = useRef(0)
  useEffect(() => {
    const controller = new AbortController()
    const currentGeneration = ++generation.current
    setState({ products: [], categories: [], hasMore: false, loading: true, error: '', loadingMore: false })
    getCatalog({ type: 'products', search, category, store }, controller.signal)
      .then(data => { if (generation.current === currentGeneration) setState({ products: data.products, categories: data.categories, hasMore: data.has_more, loading: false, error: '', loadingMore: false }) })
      .catch(error => { if (error.name !== 'AbortError' && generation.current === currentGeneration) setState(current => ({ ...current, loading: false, error: error.message })) })
    return () => { controller.abort(); generation.current++ }
  }, [search, category, store, retry])

  async function loadMore() {
    if (state.loadingMore || !state.hasMore) return
    const currentGeneration = generation.current
    setState(current => ({ ...current, loadingMore: true, error: '' }))
    try {
      const data = await getCatalog({ type: 'products', search, category, store, offset: state.products.length })
      if (generation.current === currentGeneration) setState(current => ({ ...current, products: [...current.products, ...data.products], hasMore: data.has_more, loadingMore: false }))
    } catch (error) { if (generation.current === currentGeneration) setState(current => ({ ...current, loadingMore: false, error: error.message })) }
  }
  return { ...state, loadMore, retry: () => setRetry(value => value + 1) }
}
