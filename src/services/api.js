export async function joinWaitlist(details, signal) {
  const response = await fetch('/api/waitlist', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(details), signal })
  const result = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(result.error || 'We couldn’t complete your signup. Please try again.')
  return result
}
