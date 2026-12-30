export async function joinWaitlist(details, signal) {
  const response = await fetch('/api/waitlist', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(details), signal })
  const result = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(result.error || 'We couldn’t complete your signup. Please try again.')
  return result
}

async function readJson(url, signal) {
  const response = await fetch(url, { headers: { Accept: 'application/json' }, signal })
  const result = await response.json().catch(() => ({}))
  if (!response.ok) {
    const error = new Error(result.error || 'Something went wrong. Please try again.')
    error.status = response.status
    throw error
  }
  return result
}

export function getSiteSettings(signal) {
  return readJson('/api/settings', signal)
}

export function getCatalog(params = {}, signal) {
  const search = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') search.set(key, String(value))
  })
  return readJson(`/api/catalog?${search}`, signal)
}

export function getOrders(view = '', signal) {
  return readJson(`/api/orders${view ? `?view=${encodeURIComponent(view)}` : ''}`, signal)
}

export async function updateOrders(details) {
  const response = await fetch('/api/orders', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(details) })
  const result = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(result.error || 'Something went wrong. Please try again.')
  return result
}

export function getPayment(reference, signal) {
  return readJson(`/api/payments?reference=${encodeURIComponent(reference)}`, signal)
}

export async function verifyPayment(reference) {
  const response = await fetch('/api/payments', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ reference }) })
  const result = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(result.error || 'Payment verification is temporarily unavailable.')
  return result
}

export function getWallet(signal) { return readJson('/api/payments?action=wallet', signal) }

export async function fundWallet(amount, checkoutKey) {
  const response = await fetch('/api/payments?action=wallet', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ amount, checkout_key: checkoutKey }) })
  const result = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(result.error || 'Unable to start wallet funding.')
  return result
}
