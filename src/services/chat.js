async function chatRequest(params = {}, payload, signal) {
  const query = new URLSearchParams(params).toString()
  const response = await fetch(`/api/chat${query ? `?${query}` : ''}`, {
    cache: 'no-store', signal,
    ...(payload ? { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(payload) } : { headers: { Accept: 'application/json' } }),
  })
  const result = await response.json().catch(() => ({}))
  if (!response.ok) throw new Error(result.error || 'Could not load chats. Please try again.')
  return result
}

export const getChats = signal => chatRequest({}, null, signal)
export const getChatMessages = (conversation, before, signal) => chatRequest({ conversation, ...(before ? { before } : {}) }, null, signal)
export const startStoreChat = (store, signal) => chatRequest({}, { action: 'start', store }, signal)
export const sendChatMessage = (conversation, text, signal) => chatRequest({}, { action: 'send', conversation, text }, signal)
export const markChatRead = (conversation, through, signal) => chatRequest({}, { action: 'read', conversation, through }, signal)
