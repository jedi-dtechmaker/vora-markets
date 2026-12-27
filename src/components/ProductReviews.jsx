import { useEffect, useState } from 'react'
import { Star } from 'lucide-react'
import { Link } from 'react-router-dom'
import '../pages/CommercePages.css'

export default function ProductReviews({ productId }) {
  const [state, setState] = useState({ reviews: [], loading: true, error: false })
  useEffect(() => {
    const controller = new AbortController()
    setState({ reviews: [], loading: true, error: false })
    fetch(`/api/orders?view=product_reviews&product_id=${encodeURIComponent(productId)}`, { signal: controller.signal }).then(response => { if (!response.ok) throw new Error(); return response.json() }).then(data => setState({ reviews: data.reviews, loading: false, error: false })).catch(error => { if (error.name !== 'AbortError') setState({ reviews: [], loading: false, error: true }) })
    return () => controller.abort()
  }, [productId])
  return <section className="commerce-product-reviews"><div className="commerce-card-title"><div><span className="commerce-icon"><Star size={20}/></span><h2>Customer reviews</h2></div><Link className="commerce-link-button" to="/account/reviews">Write a review</Link></div>{state.loading ? <p>Loading reviews…</p> : state.error ? <p>Reviews could not be loaded.</p> : state.reviews.length ? <div className="commerce-stack">{state.reviews.map((review, index) => <article key={index}><strong>{review.reviewer_name}</strong><span aria-label={`${review.rating} out of 5 stars`}>{'★'.repeat(Number(review.rating))}{'☆'.repeat(5 - Number(review.rating))}</span><p>{review.body}</p></article>)}</div> : <p>No reviews yet. Customers can review products after delivery.</p>}</section>
}
